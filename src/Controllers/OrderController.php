<?php

namespace Controllers;

use Core\Controller;
use Core\Middleware;
use Models\Order;
use Models\Customer;
use Models\Product;
use Models\Category;
use Models\User;

class OrderController extends Controller {

    public function __construct() {
        Middleware::permission('orders');
    }
    
    public function index() {
        $orderModel = new Order();
        $userModel = new User();
        $allocationModel = new \Models\DmAllocation();
        
        $currentStatus = $_GET['status'] ?? 'all';
        $searchQuery   = trim((string)($_GET['q'] ?? ''));

        $orders = $orderModel->all([
            'status' => $currentStatus,
            'search' => $searchQuery,
        ]);

        $routeModel = new \Models\DeliveryRoute();
        $routes = $routeModel->all(true);

        // Attach smart route suggestion for unassigned orders so confirming is 1-click fast
        foreach ($orders as &$ord) {
            if (empty($ord['delivery_route_id'])) {
                $ord['suggested_route'] = \Models\DeliveryRoute::matchRouteForOrder($ord, $routes);
            } else {
                $ord['suggested_route'] = null;
            }
        }
        unset($ord);
        
        $deliveryMen = $userModel->getByRole('delivery_man');
        $allocations = $allocationModel->getAll();

        return $this->view('admin/orders/index', [
            'title' => 'Orders', 
            'orders' => $orders,
            'routes' => $routes,
            'currentStatus' => $currentStatus,
            'searchQuery' => $searchQuery,
            'deliveryMen' => $deliveryMen,
            'allocations' => $allocations
        ]);
    }

    public function incompleteOrders() {
        $status = $_GET['status'] ?? 'all';
        try {
            $incModel = new \Models\IncompleteOrder();
            $incompletes = $incModel->all($status);
            $stats = $incModel->getStats();
        } catch (\Throwable $e) {
            error_log("OrderController::incompleteOrders error: " . $e->getMessage());
            $incompletes = [];
            $stats = [
                'today_count' => 0,
                'total_incomplete' => 0,
                'total_amount' => 0.0,
                'converted_count' => 0
            ];
        }

        return $this->view('admin/orders/incomplete', [
            'title' => 'Incomplete Orders & Abandoned Carts',
            'incompletes' => $incompletes,
            'currentStatus' => $status,
            'stats' => $stats
        ]);
    }

    public function showIncomplete() {
        $id = (int)($_GET['id'] ?? 0);
        $incModel = new \Models\IncompleteOrder();
        $inc = $incModel->find($id);
        header('Content-Type: application/json');
        if (!$inc) {
            echo json_encode(['status' => 'error', 'message' => 'Order not found']);
            exit;
        }
        echo json_encode(['status' => 'success', 'data' => $inc]);
        exit;
    }

    public function convertIncomplete() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            try {
                $incModel = new \Models\IncompleteOrder();
                $adminId = $_SESSION['user_id'] ?? null;
                $orderId = $incModel->convertToRealOrder($id, $adminId);
                $_SESSION['flash_success'] = "ইনকমপ্লিট অর্ডারটি সফলভাবে অর্ডার #{$orderId}-এ রূপান্তরিত হয়েছে!";
                $this->redirect('/admin/orders/show?id=' . $orderId);
            } catch (\Exception $e) {
                $_SESSION['flash_error'] = "অর্ডার রূপান্তর ব্যর্থ হয়েছে: " . $e->getMessage();
                $this->redirect('/admin/orders/incomplete');
            }
        }
        $this->redirect('/admin/orders/incomplete');
    }

    public function deleteIncomplete() {
        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $id = (int)($_POST['id'] ?? 0);
            $incModel = new \Models\IncompleteOrder();
            $incModel->delete($id);
            $_SESSION['flash_success'] = "ইনকমপ্লিট অর্ডার মুছে ফেলা হয়েছে।";
        }
        $this->redirect('/admin/orders/incomplete');
    }

    public function packagingList() {
        $orderModel = new Order();
        $orders = $orderModel->all();
        
        $tab = $_GET['tab'] ?? 'new';
        $filteredOrders = [];
        $pickList = [];

        if ($tab === 'new') {
            $filteredOrders = array_filter($orders, fn($o) => strtolower(trim($o['status'])) === 'packaging');
        } elseif ($tab === 'picking') {
            $pickingOrders = array_filter($orders, fn($o) => strtolower(trim($o['status'])) === 'picking');
            
            // Calculate aggregated pick list and attach items
            foreach ($pickingOrders as $o) {
                // Fetch items for this order
                $items = $orderModel->find($o['id'])['items'] ?? [];
                $o['items'] = $items;
                $filteredOrders[] = $o; // Add to filtered list with items
                
                foreach ($items as $item) {
                    $pid = $item['product_id'];
                    $variant = $item['unit_title'] ?? '';
                    $key = $pid . '_' . $variant;
                    if (!isset($pickList[$key])) {
                        $pickList[$key] = [
                            'name' => $item['product_name'],
                            'variant' => $variant,
                            'qty' => 0,
                            'image' => $item['image_path'] ?? ''
                        ];
                    }
                    $pickList[$key]['qty'] += floatval($item['quantity']);
                }
            }
        }
        
        return $this->view('admin/orders/packaging', [
            'title' => 'Packaging List', 
            'orders' => $filteredOrders,
            'tab' => $tab,
            'pickList' => $pickList
        ]);
    }

    public function bulkReceivePackaging() {
        $orderIds = $_POST['order_ids'] ?? [];
        if (!empty($orderIds) && is_array($orderIds)) {
            $orderModel = new Order();
            foreach ($orderIds as $id) {
                // Ensure it's in packaging status before receiving
                $order = $orderModel->find($id);
                if ($order && strtolower(trim($order['status'])) === 'packaging') {
                    $orderModel->updateStatus($id, 'picking');
                }
            }
        }
        
        $_SESSION['success'] = "Selected orders received for packaging.";
        $this->redirect('/admin/orders/packaging?tab=picking');
        exit;
    }

    public function changeStatus() {
        $order_id = (int)($_POST['order_id'] ?? 0);
        $status   = strtolower(trim((string)($_POST['status'] ?? '')));
        $reason   = trim((string)($_POST['override_reason'] ?? ''));
        $isOverride = !empty($_POST['super_admin_override']);
        $postedRouteId = !empty($_POST['delivery_route_id']) ? (int)$_POST['delivery_route_id'] : 0;
        $redirect = $_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? '/admin/orders';

        $allowedStatuses = ['pending', 'processing', 'packaging', 'picking', 'dispatch', 'out_for_delivery', 'delivered', 'cancelled', 'returned'];
        if (!$order_id || !in_array($status, $allowedStatuses, true)) {
            $_SESSION['error'] = 'অবৈধ অর্ডার স্ট্যাটাস অনুরোধ।';
            $this->redirect($redirect);
            exit;
        }

        $orderModel = new Order();
        $order = $orderModel->find($order_id);
        if (!$order) {
            $_SESSION['error'] = 'অর্ডারটি খুঁজে পাওয়া যায়নি।';
            $this->redirect($redirect);
            exit;
        }

        // If a Delivery Route was selected right alongside Confirm / Status Change, save it first!
        $routeModel = new \Models\DeliveryRoute();
        $effectiveRouteId = $postedRouteId > 0 ? $postedRouteId : (int)($order['delivery_route_id'] ?? 0);
        if ($postedRouteId > 0 && $postedRouteId !== (int)($order['delivery_route_id'] ?? 0)) {
            $routeModel->assignOrderToRoute($order_id, $postedRouteId, null, false);
        }

        // MANDATORY ROUTE GUARD: Order CANNOT enter packaging, picking, dispatch or out_for_delivery without a Delivery Route!
        $routeRequiredStatuses = ['packaging', 'picking', 'dispatch', 'out_for_delivery'];
        if (in_array($status, $routeRequiredStatuses, true) && $effectiveRouteId <= 0) {
            $_SESSION['error'] = "⚠️ অর্ডার #{$order_id}-এ ডেলিভারি রুট সিলেক্ট করা হয়নি! ডেলিভারি রুট সেট না করে অর্ডারটি প্যাকেজিং বা ডিসপ্যাচে পাঠানো যাবে না।";
            $this->redirect($redirect);
            exit;
        }

        $oldStatus = strtolower(trim((string)($order['status'] ?? 'pending')));
        $isSuperAdmin = \Core\Auth::isAdmin();

        // Restricted override transitions: cancelling/reverting from packaging, picking, dispatch, out_for_delivery, delivered, or restoring cancelled/returned
        $lockedStatuses = ['packaging', 'picking', 'dispatch', 'out_for_delivery', 'delivered', 'cancelled', 'returned'];
        $normalAllowedFromLocked = [
            'packaging' => ['picking', 'dispatch'],
            'picking'   => ['dispatch', 'out_for_delivery'],
            'dispatch'  => ['out_for_delivery'],
            'cancelled' => ['returned'],
        ];
        $needsSuperAdmin = $isOverride || (
            in_array($oldStatus, $lockedStatuses, true)
            && !in_array($status, $normalAllowedFromLocked[$oldStatus] ?? [], true)
        );

        if ($needsSuperAdmin && !$isSuperAdmin) {
            $_SESSION['error'] = 'এই স্ট্যাটাস পরিবর্তন (Override) শুধুমাত্র সুপার অ্যাডমিন করতে পারবেন।';
            $this->redirect($redirect);
            exit;
        }

        if ($oldStatus === $status) {
            $this->redirect($redirect);
            exit;
        }

        // Safe inventory sync on cancel / restore
        try {
            if ($status === 'cancelled' && !in_array($oldStatus, ['cancelled', 'returned'], true)) {
                $orderModel->restoreOrderStock($order_id);
            } elseif (in_array($oldStatus, ['cancelled', 'returned'], true) && !in_array($status, ['cancelled', 'returned'], true)) {
                $orderModel->deductOrderStock($order_id);
            }
        } catch (\Throwable $stockEx) {
            error_log("OrderController::changeStatus stock sync error: " . $stockEx->getMessage());
        }

        $actorName = $_SESSION['name'] ?? ($_SESSION['username'] ?? 'Admin');
        $logMsg = $needsSuperAdmin
            ? ("🛡️ Super Admin Override ({$actorName}): " . ucfirst(str_replace('_', ' ', $oldStatus)) . " → " . ucfirst(str_replace('_', ' ', $status)) . ($reason !== '' ? " | কারণ: {$reason}" : ''))
            : null;

        $orderModel->updateStatus($order_id, $status, $logMsg);
        $_SESSION['success'] = "অর্ডার #{$order_id} এর স্ট্যাটাস " . ucfirst(str_replace('_', ' ', $oldStatus)) . " থেকে " . ucfirst(str_replace('_', ' ', $status)) . " করা হয়েছে।";

        $this->redirect($redirect);
        exit;
    }

    /**
     * Set or update an order's Delivery Route from Order List or Order Detail page (before dispatch)
     */
    public function assignRoute() {
        $orderId  = (int)($_POST['order_id'] ?? 0);
        $routeId  = !empty($_POST['delivery_route_id']) ? (int)$_POST['delivery_route_id'] : null;
        $redirect = $_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? '/admin/orders';

        if ($orderId > 0) {
            $routeModel = new \Models\DeliveryRoute();
            $routeModel->assignOrderToRoute($orderId, $routeId, null, false);
            if ($routeId) {
                $r = $routeModel->find($routeId);
                $rLabel = $r ? ($r['route_code'] . ' — ' . $r['name']) : "#{$routeId}";
                $_SESSION['success'] = "🗺️ অর্ডার #{$orderId}-এর ডেলিভারি রুট সেট করা হয়েছে: {$rLabel}";
            } else {
                $_SESSION['success'] = "অর্ডার #{$orderId}-এর ডেলিভারি রুট সরানো হয়েছে।";
            }
        }

        $this->redirect($redirect);
        exit;
    }

    public function show() {
        $id = $_GET['id'] ?? null;
        if (!$id) {
            $this->redirect('/admin/orders');
            exit;
        }

        $orderModel = new Order();
        $order = $orderModel->find($id);

        if (!$order) {
            $this->redirect('/admin/orders');
            exit;
        }

        $userModel = new \Models\User();
        $deliveryMen = $userModel->getByRole('delivery_man');

        $routeModel = new \Models\DeliveryRoute();
        $routes = $routeModel->all(true);
        $suggestedRoute = empty($order['delivery_route_id'])
            ? \Models\DeliveryRoute::matchRouteForOrder($order, $routes)
            : null;
        
        $trackingHistory = $orderModel->getTrackingHistory($id);

        return $this->view('admin/orders/show', [
            'title' => 'Invoice #' . $order['id'], 
            'order' => $order,
            'deliveryMen' => $deliveryMen,
            'routes' => $routes,
            'suggestedRoute' => $suggestedRoute,
            'trackingHistory' => $trackingHistory
        ]);
    }

    public function assign() {
        $order_id = $_POST['order_id'] ?? null;
        $delivery_man_id = isset($_POST['delivery_man_id']) ? trim($_POST['delivery_man_id']) : null;

        if ($order_id) {
            $orderModel = new Order();
            $orderModel->assignDeliveryMan($order_id, !empty($delivery_man_id) ? $delivery_man_id : null);
        }
        
        $redirect = $_POST['redirect'] ?? $_SERVER['HTTP_REFERER'] ?? '/sodai-dorkar/public/admin/orders';
        $this->redirect($redirect);
        exit;
    }

    public function create() {
        $customerModel = new Customer();
        $productModel = new Product();
        
        $customers = $customerModel->all();
        $products = $productModel->all();

        // Check for pre-selected customer
        $selectedCustomerId = $_GET['customer_id'] ?? null;

        $categoryModel = new Category();
        $categories = $categoryModel->all();

        $settingModel = new \Models\Setting();
        $settings = $settingModel->getAll();

        return $this->view('admin/orders/create', [
            'title' => 'New Order',
            'customers' => $customers,
            'products' => $products,
            'categories' => $categories,
            'settings' => $settings,
            'selectedCustomerId' => $selectedCustomerId
        ]);
    }

    public function store() {
        // Expecting JSON payload because the form is complex
        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid data']);
            exit;
        }

        if (session_status() === PHP_SESSION_NONE) session_start();
        $agentId = $_SESSION['user_id'] ?? null;

        // Fetch Customer Location Data
        $customerModel = new Customer();
        $customer = $customerModel->find($input['customer_id']);

        $orderData = [
            'customer_id' => $input['customer_id'],
            'agent_id' => $agentId,
            'area_id' => $customer['area_id'] ?? null,
            'zone_id' => $customer['zone_id'] ?? null,
            'point_id' => $customer['point_id'] ?? null,
            'total_amount' => $input['total'],
            'delivery_charge' => $input['delivery_charge'] ?? 0,
            'delivery_address' => $input['address'] ?? ($customer['address_details'] ?? ''),
            'contact_number' => $input['phone'] ?? ($customer['phone'] ?? ''),
            'latitude' => $input['latitude'] ?? ($customer['latitude'] ?? null),
            'longitude' => $input['longitude'] ?? ($customer['longitude'] ?? null)
        ];

        try {
            $orderModel = new Order();
            
            // Check for existing pending order
            $pendingOrder = $orderModel->findPendingByCustomer($input['customer_id']);
            
            if ($pendingOrder) {
                // Merge into existing order
                $orderModel->addItemsToOrder($pendingOrder['id'], $pendingOrder['total_amount'], $input['items']);
                $orderId = $pendingOrder['id'];
                $msg = "Added to existing Order #" . $orderId;
            } else {
                // Create new order
                $orderId = $orderModel->createTransaction($orderData, $input['items']);
                $msg = "Order created successfully!";
            }

            if (!empty($input['mark_delivered'])) {
                $orderModel->updateDeliveryStatus($orderId, 'delivered', 'cash');
            } else {
                // Auto assign order to area rider if enabled is removed from here
                // It now happens in Dispatch phase
            }
            
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json');
            $redirectUrl = !empty($input['mark_delivered']) 
                ? '/sodai-dorkar/public/admin/orders/show?id=' . $orderId 
                : '/sodai-dorkar/public/admin/orders';
            echo json_encode(['success' => true, 'order_id' => $orderId, 'message' => $msg, 'redirect' => $redirectUrl]);
        } catch (\Exception $e) {
            if (ob_get_length()) ob_clean();
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }

    public function edit() {
        $id = $_GET['id'] ?? null;
        if (!$id) {
            $this->redirect('/admin/orders');
            exit;
        }

        $orderModel = new Order();
        $order = $orderModel->find($id);

        if (!$order) {
            $this->redirect('/admin/orders');
            exit;
        }

        $customerModel = new Customer();
        $productModel = new Product();
        $categoryModel = new Category();

        return $this->view('admin/orders/edit', [
            'title' => 'Edit Order #' . $order['id'],
            'order' => $order,
            'customers' => $customerModel->all(),
            'products' => $productModel->all(),
            'categories' => $categoryModel->all(),
            'selectedCustomerId' => $order['customer_id']
        ]);
    }

    public function update() {
        $id = $_GET['id'] ?? null;
        if (!$id) {
             http_response_code(400); 
             header('Content-Type: application/json');
             echo json_encode(['error' => 'Missing ID']); 
             exit; 
        }

        $input = json_decode(file_get_contents('php://input'), true);

        if (!$input) {
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Invalid data']);
            exit;
        }

        // 1. Restore Stock for Old Items and update order
        $orderModel = new Order();
        $oldOrder = $orderModel->find($id);
        
        $discount = floatval($input['discount_amount'] ?? 0);
        $deliveryCharge = floatval($input['delivery_charge'] ?? ($oldOrder['delivery_charge'] ?? 0));
        $total = floatval($input['total'] ?? 0);
        $subtotal = floatval($input['subtotal'] ?? ($total + $discount - $deliveryCharge));
        $originalAmount = $subtotal + $deliveryCharge;

        try {
            $orderModel->updateTransaction($id, [
                'customer_id' => $input['customer_id'],
                'total_amount' => $total,
                'original_amount' => $originalAmount,
                'delivery_charge' => $deliveryCharge,
                'delivery_discount' => $discount,
                'amount_changed_by' => 'admin',
                'amount_change_reason' => 'Admin Order Edit',
                'delivery_address' => $input['address'] ?? ($oldOrder['delivery_address'] ?? ''), 
                'contact_number' => $input['phone'] ?? ($oldOrder['contact_number'] ?? '')
            ], $input['items']);

            $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
            if (ob_get_length()) ob_clean();
            header('Content-Type: application/json');
            echo json_encode(['success' => true, 'message' => 'Order Updated', 'redirect' => $base . '/admin/orders']);

        } catch (\Exception $e) {
            if (ob_get_length()) ob_clean();
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'error' => $e->getMessage()]);
        }
        exit;
    }
    public function checkPending() {
        $customerId = $_GET['customer_id'] ?? null;
        if (!$customerId) {
            echo json_encode(['success' => false]);
            exit;
        }

        $orderModel = new Order();
        $pendingOrder = $orderModel->findPendingByCustomer($customerId);
        
        $stats = $orderModel->getCustomerStats($customerId);

        echo json_encode([
            'success' => true,
            'exists' => !!$pendingOrder,
            'order' => $pendingOrder,
            'stats' => $stats
        ]);
        exit;
    }

    public function invoice() {
        $id = $_GET['id'] ?? null;
        if (!$id) die("Order ID required");

        $orderModel = new Order();
        $order = $orderModel->find($id);
        
        $settingModel = new \Models\Setting();
        $settings = $settingModel->getAll();

        return $this->view('admin/orders/invoice', [
            'order' => $order,
            'settings' => $settings
        ], false);
    }

    public function posReceipt() {
        $id = $_GET['id'] ?? null;
        if (!$id) die("Order ID required");

        $orderModel = new Order();
        $order = $orderModel->find($id);
        
        $settingModel = new \Models\Setting();
        $settings = $settingModel->getAll();

        return $this->view('admin/orders/pos_receipt', [
            'order' => $order,
            'settings' => $settings
        ], false);
    }

    public function label() {
        $id = $_GET['id'] ?? null;
        if (!$id) die("Order ID required");

        $orderModel = new Order();
        $order = $orderModel->find($id);
        
        $settingModel = new \Models\Setting();
        $settings = $settingModel->getAll();

        return $this->view('admin/orders/label', [
            'order' => $order, 
            'settings' => $settings
        ], false);
    }

    public function adjustAmount() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $orderId = $_POST['order_id'] ?? null;
        $adjustmentType = $_POST['adjustment_type'] ?? 'discount'; // 'discount' or 'new_total'
        $amountValue = floatval($_POST['amount_value'] ?? 0);
        $reason = trim($_POST['amount_change_reason'] ?? '');

        if ($orderId) {
            $orderModel = new Order();
            if ($adjustmentType === 'new_total') {
                $orderModel->adjustOrderAmount($orderId, $amountValue, 0, $reason, 'admin');
            } else {
                $orderModel->adjustOrderAmount($orderId, null, $amountValue, $reason, 'admin');
            }
            $_SESSION['success'] = "Order #{$orderId} amount adjusted successfully!";
        }

        $redirect = $_POST['redirect'] ?? ('/sodai-dorkar/public/admin/orders/show?id=' . $orderId);
        $this->redirect($redirect);
        exit;
    }

    /**
     * Catch-Weight Item Adjustment endpoint
     * Updates item actual weighed weight, recalculates totals and stock
     */
    public function adjustItemWeight() {
        if (session_status() === PHP_SESSION_NONE) session_start();
        $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';

        $orderId = intval($_POST['order_id'] ?? 0);
        $itemId = intval($_POST['item_id'] ?? 0);
        $newQuantity = floatval($_POST['actual_quantity'] ?? 0);
        $reason = trim($_POST['weight_reason'] ?? '');

        if ($orderId > 0 && $itemId > 0 && $newQuantity > 0) {
            $orderModel = new Order();
            $res = $orderModel->adjustItemWeight($orderId, $itemId, $newQuantity, $reason, 'admin');
            if (!empty($res['success'])) {
                $_SESSION['success'] = $res['message'];
            } else {
                $_SESSION['error'] = $res['error'] ?? 'ওজন সমন্বয় করতে সমস্যা হয়েছে।';
            }
        } else {
            $_SESSION['error'] = 'সঠিক অর্ডার, আইটেম ও ওজন ইনপুট দিন।';
        }

        $redirect = $_POST['redirect'] ?? ($base . '/admin/orders/show?id=' . $orderId);
        $this->redirect($redirect);
        exit;
    }

    public function updateNotes() {
        if (session_status() === PHP_SESSION_NONE) session_start();

        $isJson = (isset($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false)
                  || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)
                  || (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        $input = $_POST;
        if (empty($input)) {
            $raw = file_get_contents('php://input');
            if (!empty($raw)) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) $input = $decoded;
            }
        }

        $orderId = $input['order_id'] ?? null;
        $adminNote = isset($input['admin_note']) ? trim($input['admin_note']) : null;
        $riderNote = isset($input['rider_note']) ? trim($input['rider_note']) : null;

        if ($orderId) {
            $orderModel = new Order();
            $orderModel->updateNotes($orderId, $adminNote, $riderNote);
            $_SESSION['success'] = "Order notes updated successfully!";

            if ($isJson) {
                if (ob_get_length()) ob_clean();
                header('Content-Type: application/json');
                echo json_encode([
                    'success' => true,
                    'message' => 'Admin note saved successfully!',
                    'admin_note' => $adminNote
                ]);
                exit;
            }
        } else {
            if ($isJson) {
                if (ob_get_length()) ob_clean();
                http_response_code(400);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'error' => 'Order ID is required']);
                exit;
            }
        }

        $redirect = $input['redirect'] ?? ('/sodai-dorkar/public/admin/orders/show?id=' . $orderId);
        $this->redirect($redirect);
        exit;
    }

    public function returns() {
        $orderModel = new Order();
        $sql = "SELECT DISTINCT o.*, 
                       c.name as customer_name, c.phone as customer_phone,
                       dm.name as rider_name
                FROM orders o
                LEFT JOIN order_items oi ON o.id = oi.order_id
                LEFT JOIN customers c ON o.customer_id = c.id
                LEFT JOIN users dm ON o.delivery_man_id = dm.id
                WHERE o.status = 'returned' OR oi.return_qty > 0
                ORDER BY o.updated_at DESC";
        $pendingReturns = $orderModel->getDb()->query($sql)->fetchAll(\PDO::FETCH_ASSOC);

        foreach ($pendingReturns as &$order) {
            $order['items'] = $orderModel->getDb()->query(
                "SELECT oi.*, p.name as product_name 
                 FROM order_items oi 
                 JOIN products p ON oi.product_id = p.id 
                 WHERE oi.order_id = ? AND (oi.return_qty > 0 OR ? = 'returned')", 
                [$order['id'], $order['status']]
            )->fetchAll(\PDO::FETCH_ASSOC);
        }

        return $this->view('admin/orders/returns', [
            'title' => 'Returns & Damage Management',
            'returns' => $pendingReturns
        ]);
    }

    public function processReturn() {
        $orderId = $_POST['order_id'] ?? null;
        $action = $_POST['action'] ?? null; // 'receive' or 'damage'
        $adminNote = trim($_POST['admin_note'] ?? '');

        if ($orderId && $action) {
            $orderModel = new Order();
            $order = $orderModel->find($orderId);

            if ($order) {
                $db = $orderModel->getDb();
                $isFullReturn = ($order['status'] === 'returned');
                
                // Get all items that need processing
                $items = $db->query("SELECT * FROM order_items WHERE order_id = ?", [$orderId])->fetchAll(\PDO::FETCH_ASSOC);
                
                $stockRestored = false;
                $hasItemsToProcess = false;

                foreach ($items as $item) {
                    $qtyToProcess = 0;
                    if ($isFullReturn) {
                        $qtyToProcess = $item['quantity'];
                    } elseif ($item['return_qty'] > 0 || $item['damage_qty'] > 0) {
                        // For partial returns, only process what was marked returned by the rider.
                        // Since they marked it during delivery, we just handle what's pending.
                        $qtyToProcess = $item['return_qty'] + $item['damage_qty'];
                    }

                    if ($qtyToProcess > 0) {
                        $hasItemsToProcess = true;
                        if ($action === 'receive') {
                            $db->query("UPDATE products SET stock = stock + ? WHERE id = ?", [$qtyToProcess, $item['product_id']]);
                            $stockRestored = true;
                        }
                    }
                }

                if ($hasItemsToProcess) {
                    if ($isFullReturn) {
                        $newStatus = ($action === 'receive') ? 'return_received' : 'damaged';
                        $orderModel->updateStatus($orderId, $newStatus);
                    } else {
                        // It was a partial return, we processed the items.
                        // We reset return_qty and damage_qty to 0 so they don't show up in Returns page again
                        $db->query("UPDATE order_items SET return_qty = 0, damage_qty = 0 WHERE order_id = ?", [$orderId]);
                    }

                    $msg = $stockRestored ? "Returns processed successfully. Stock has been restored." : "Products marked as damaged. Stock was NOT restored.";

                    if (!empty($adminNote)) {
                        $newNote = "Admin Note (" . date('d M Y') . "): " . $adminNote;
                        $existingNote = $order['admin_note'];
                        $finalNote = $existingNote ? $existingNote . "\n" . $newNote : $newNote;
                        $orderModel->updateNotes($orderId, $finalNote, $order['rider_note']);
                    }

                    $_SESSION['success'] = $msg;
                } else {
                    $_SESSION['error'] = "No returnable items found for this order.";
                }
            } else {
                $_SESSION['error'] = "Order not found.";
            }
        }

        $this->redirect('/admin/orders/returns');
        exit;
    }
}
