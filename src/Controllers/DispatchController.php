<?php

namespace Controllers;

use Core\Controller;
use Core\Middleware;
use Models\Order;
use Models\User;
use Models\DeliveryRoute;

class DispatchController extends Controller {

    public function __construct() {
        Middleware::permission('dispatch');
    }

    private function base(): string {
        return (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
    }

    public function index() {
        $routeModel = new DeliveryRoute();
        $userModel  = new User();

        $routeFilter  = $_GET['route_id'] ?? 'all';
        $statusFilter = $_GET['status'] ?? 'all';
        $searchQuery  = trim((string)($_GET['q'] ?? ''));

        $routes = $routeModel->all(true);
        $allActiveOrders = $routeModel->getActiveDispatchOrders([]);
        $orders = ($routeFilter === 'all' && $statusFilter === 'all' && $searchQuery === '')
            ? $allActiveOrders
            : $routeModel->getActiveDispatchOrders([
                'route_id' => $routeFilter,
                'status'   => $statusFilter,
                'search'   => $searchQuery,
            ]);

        // Compute per-route live parcel counts, COD totals & auto-match suggestions
        $routeStats = [];
        foreach ($routes as $r) {
            $routeStats[(int)$r['id']] = ['count' => 0, 'cod_total' => 0.0];
        }
        $unassignedCount = 0;
        $autoMatchableCount = 0;

        foreach ($allActiveOrders as $ao) {
            $rid = !empty($ao['delivery_route_id']) ? (int)$ao['delivery_route_id'] : 0;
            if ($rid > 0 && isset($routeStats[$rid])) {
                $routeStats[$rid]['count']++;
                $routeStats[$rid]['cod_total'] += (float)($ao['total_amount'] ?? 0);
            } else {
                $unassignedCount++;
                if (DeliveryRoute::matchRouteForOrder($ao, $routes)) {
                    $autoMatchableCount++;
                }
            }
        }

        // Attach smart suggestion to each displayed order if unassigned
        foreach ($orders as &$ord) {
            if (empty($ord['delivery_route_id'])) {
                $ord['suggested_match'] = DeliveryRoute::matchRouteForOrder($ord, $routes);
            } else {
                $ord['suggested_match'] = null;
            }
        }
        unset($ord);

        $deliveryMen = $userModel->getByRole('delivery_man');

        return $this->view('admin/dispatch/index', [
            'title'              => 'রুট ও ডিসপ্যাচ বোর্ড (Smart Route Dispatch)',
            'orders'             => $orders,
            'routes'             => $routes,
            'routeStats'         => $routeStats,
            'unassignedCount'    => $unassignedCount,
            'autoMatchableCount' => $autoMatchableCount,
            'totalActiveCount'   => count($allActiveOrders),
            'deliveryMen'        => $deliveryMen,
            'routeFilter'        => $routeFilter,
            'statusFilter'       => $statusFilter,
            'searchQuery'        => $searchQuery,
        ]);
    }

    public function saveRoute() {
        $routeModel = new DeliveryRoute();
        $id = !empty($_POST['route_id']) ? (int)$_POST['route_id'] : null;
        $routeModel->save($_POST, $id);

        // If editing an existing route and user checked "update active orders' rider"
        if ($id && !empty($_POST['sync_active_orders']) && !empty($_POST['default_rider_id'])) {
            $newRiderId = (int)$_POST['default_rider_id'];
            $config = require __DIR__ . '/../../config/database.php';
            $db = new \Core\Database($config);
            $db->query(
                "UPDATE orders SET delivery_man_id = ? WHERE delivery_route_id = ? AND LOWER(COALESCE(status, 'pending')) NOT IN ('delivered', 'cancelled', 'returned')",
                [$newRiderId, $id]
            );
        }

        $_SESSION['success'] = $id ? 'রুট সফলভাবে আপডেট করা হয়েছে!' : 'নতুন ডেলিভারি রুট তৈরি হয়েছে!';
        header('Location: ' . $this->base() . '/admin/dispatch');
        exit;
    }

    public function deleteRoute() {
        $id = (int)($_POST['route_id'] ?? 0);
        if ($id > 0) {
            (new DeliveryRoute())->delete($id);
            $_SESSION['success'] = 'রুট মুছে ফেলা হয়েছে (কোনো অর্ডার মুছে যায়নি)।';
        }
        header('Location: ' . $this->base() . '/admin/dispatch');
        exit;
    }

    public function createStarterRoutes() {
        $count = (new DeliveryRoute())->createStarterRoutes();
        $_SESSION['success'] = "✅ ৪ দিকের {$count}টি স্টার্টার রুট তৈরি হয়েছে! এখন প্রতিটি রুটে রাইডার ও এলাকার কীওয়ার্ড আপনার মতো করে এডিট করুন।";
        header('Location: ' . $this->base() . '/admin/dispatch');
        exit;
    }

    /**
     * 1-Click Quick Assign a Single Order to a Route (+ auto-assign its Rider!)
     */
    public function quickAssignRoute() {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $routeId = !empty($_POST['route_id']) ? (int)$_POST['route_id'] : null;
        $markOut = !empty($_POST['mark_out_for_delivery']);

        if ($orderId > 0) {
            $order = (new Order())->find($orderId);
            if ($order && strtolower(trim((string)($order['status'] ?? 'pending'))) === 'pending') {
                $_SESSION['error'] = "পেন্ডিং অর্ডার (#{$orderId}) ডিসপ্যাচ বোর্ড থেকে পরিবর্তন করা যাবে না। প্রথমে Orders পেজ থেকে রুট সিলেক্ট করে অর্ডারটি কনফার্ম করুন।";
            } else {
                (new DeliveryRoute())->assignOrderToRoute($orderId, $routeId, null, $markOut);
                $_SESSION['success'] = $routeId
                    ? "অর্ডার #{$orderId} সফলভাবে রুটে ও রাইডারের নামে অ্যাসাইন হয়েছে।"
                    : "অর্ডার #{$orderId} এর রুট সরানো হয়েছে।";
            }
        }

        $redirect = $_POST['redirect'] ?? ($_SERVER['HTTP_REFERER'] ?? ($this->base() . '/admin/dispatch'));
        header('Location: ' . $redirect);
        exit;
    }

    /**
     * 1-Click Smart Auto-Match ALL Unassigned Active Orders by Address Keywords
     */
    public function autoMatchRoutes() {
        $routeModel = new DeliveryRoute();
        $routes = $routeModel->all(true);
        $markOut = !empty($_POST['mark_out_for_delivery']);

        if (empty($routes)) {
            $_SESSION['error'] = 'প্রথমে অন্তত ১টি ডেলিভারি রুট ও কীওয়ার্ড তৈরি করুন।';
            header('Location: ' . $this->base() . '/admin/dispatch');
            exit;
        }

        $unassigned = $routeModel->getActiveDispatchOrders(['route_id' => 'unassigned']);
        $matched = 0;

        foreach ($unassigned as $ord) {
            $hit = DeliveryRoute::matchRouteForOrder($ord, $routes);
            if ($hit && !empty($hit['route']['id'])) {
                $routeModel->assignOrderToRoute((int)$ord['id'], (int)$hit['route']['id'], null, $markOut);
                $matched++;
            }
        }

        if ($matched > 0) {
            $_SESSION['success'] = "⚡ দারুণ! ঠিকানা মিলিয়ে {$matched}টি অর্ডার অটোমেটিক সংশ্লিষ্ট রুট ও রাইডারে অ্যাসাইন করা হয়েছে!";
        } else {
            $_SESSION['error'] = 'নতুন কোনো আন-অ্যাসাইন্ড অর্ডারের ঠিকানা রুটের কীওয়ার্ডের সাথে মেলেনি। তালিকা থেকে ১ ক্লিকে রুট বাটনে ট্যাপ করে অ্যাসাইন করুন।';
        }

        header('Location: ' . $this->base() . '/admin/dispatch');
        exit;
    }

    /**
     * Printable Route Delivery Manifest Sheet for a Rider
     */
    public function routeSheet() {
        $routeId = (int)($_GET['route_id'] ?? 0);
        $routeModel = new DeliveryRoute();
        $route = $routeId > 0 ? $routeModel->find($routeId) : null;
        $orders = $routeModel->getActiveDispatchOrders(['route_id' => $routeId > 0 ? $routeId : 'unassigned']);

        $siteName = 'Sohoz Sodai';
        $sitePhone = '';
        try {
            $siteName = \Models\Setting::get('site_title') ?: 'Sohoz Sodai';
            $sitePhone = \Models\Setting::get('contact_phone') ?: \Models\Setting::get('store_phone') ?: '';
        } catch (\Throwable $e) {}

        return \Core\View::render('admin/dispatch/route_sheet', [
            'route'     => $route,
            'orders'    => $orders,
            'siteName'  => $siteName,
            'sitePhone' => $sitePhone,
            'base'      => $this->base(),
        ]);
    }

    public function bulkAction() {
        $action   = $_POST['action'] ?? null;
        $orderIds = $_POST['order_ids'] ?? [];
        $base     = $this->base();

        if (empty($orderIds)) {
            $_SESSION['error'] = 'অনুগ্রহ করে অন্তত ১টি অর্ডার সিলেক্ট করুন।';
            header("Location: {$base}/admin/dispatch");
            exit;
        }

        $orderModel = new Order();
        $routeModel = new DeliveryRoute();

        // Filter out any pending orders so pending orders can NEVER be dispatched or re-routed from Dispatch Board
        $nonPendingIds = [];
        foreach ($orderIds as $oid) {
            $ord = $orderModel->find((int)$oid);
            if ($ord && strtolower(trim((string)($ord['status'] ?? 'pending'))) !== 'pending') {
                $nonPendingIds[] = (int)$oid;
            }
        }
        if (empty($nonPendingIds)) {
            $_SESSION['error'] = 'পেন্ডিং অর্ডার ডিসপ্যাচ বোর্ড থেকে প্রসেস করা যাবে না। প্রথমে Orders পেজ থেকে রুট সেট করে কনফার্ম করুন।';
            header("Location: {$base}/admin/dispatch");
            exit;
        }
        $orderIds = $nonPendingIds;

        if ($action === 'print_invoices') {
            $ids = implode(',', array_map('intval', $orderIds));
            header("Location: {$base}/admin/orders/invoice?id=" . (int)$orderIds[0]);
            exit;
        }

        if ($action === 'assign_route') {
            $routeId = (int)($_POST['bulk_route_id'] ?? 0);
            $markOut = !empty($_POST['mark_out_for_delivery']);
            if ($routeId > 0) {
                foreach ($orderIds as $id) {
                    $routeModel->assignOrderToRoute((int)$id, $routeId, null, $markOut);
                }
                $_SESSION['success'] = count($orderIds) . 'টি অর্ডার নির্বাচিত রুট ও রাইডারে অ্যাসাইন করা হয়েছে!';
            } else {
                $_SESSION['error'] = 'অনুগ্রহ করে একটি রুট সিলেক্ট করুন।';
            }
            header("Location: {$base}/admin/dispatch");
            exit;
        }

        if ($action === 'mark_out_for_delivery' || $action === 'mark_shipped') {
            $targetStatus = ($action === 'mark_out_for_delivery') ? 'out_for_delivery' : 'dispatch';
            foreach ($orderIds as $id) {
                $orderModel->updateStatus((int)$id, $targetStatus);
            }
            $_SESSION['success'] = count($orderIds) . 'টি অর্ডারের স্ট্যাটাস আপডেট হয়েছে।';
        }

        if ($action === 'assign_delivery') {
            $dmId = !empty($_POST['delivery_man_id']) ? (int)$_POST['delivery_man_id'] : null;
            if ($dmId) {
                foreach ($orderIds as $id) {
                    $orderModel->assignDeliveryMan((int)$id, $dmId);
                }
                $_SESSION['success'] = count($orderIds) . 'টি অর্ডার রাইডারের নামে অ্যাসাইন করা হয়েছে।';
            }
        }

        if ($action === 'auto_assign') {
            $routes = $routeModel->all(true);
            $cnt = 0;
            foreach ($orderIds as $id) {
                $order = $orderModel->find((int)$id);
                if (!$order) continue;
                $hit = DeliveryRoute::matchRouteForOrder($order, $routes);
                if ($hit) {
                    $routeModel->assignOrderToRoute((int)$id, (int)$hit['route']['id'], null, true);
                    $cnt++;
                } elseif (!empty($order['area_id'])) {
                    $orderModel->autoAssignOrder((int)$id, $order['area_id']);
                    $cnt++;
                }
            }
            $_SESSION['success'] = "{$cnt}টি অর্ডার অটো-অ্যাসাইন করা হয়েছে।";
        }

        header("Location: {$base}/admin/dispatch");
        exit;
    }
}
