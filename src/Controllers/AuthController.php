<?php

namespace Controllers;

use Core\View;
use Core\Database;
use Core\Auth;

class AuthController {
    
    public function showLogin() {
        // Prevent mobile browsers / Cloudflare / LiteSpeed from caching a stale CSRF token on the login page
        if (!headers_sent()) {
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
            header('Pragma: no-cache');
            header('Expires: 0');
        }
        Auth::restoreSessionFromCookie();
        if (Auth::check()) {
            $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
            $role = Auth::role();
            if ($role === 'delivery_man') {
                header("Location: {$base}/delivery/dashboard");
            } elseif ($role === 'agent') {
                header("Location: {$base}/agent/dashboard");
            } else {
                header("Location: {$base}/admin/dashboard");
            }
            exit;
        }
        return View::render('auth.login');
    }

    public function login() {
        $username = trim((string)($_POST['username'] ?? ''));
        // Convert Bangla digits to English digits if someone logs in with Bangla phone number on mobile
        $username = str_replace(['০','১','২','৩','৪','৫','৬','৭','৮','৯'], ['0','1','2','3','4','5','6','7','8','9'], $username);
        $password = (string)($_POST['password'] ?? '');

        if (empty($username) || empty($password)) {
            return View::render('auth.login', ['error' => 'Please fill in all fields']);
        }

        // Brute-Force Rate Limiting (max 6 failed attempts per 15 minutes per IP + username)
        $clientIp = \Core\Security::clientIp();
        $ipLimit  = \Core\Security::checkRateLimit('admin_login_ip', $clientIp, 12, 900);
        $accLimit = \Core\Security::checkRateLimit('admin_login_acc', $clientIp . '|' . strtolower($username), 6, 900);
        if ($ipLimit['blocked'] || $accLimit['blocked']) {
            $waitMins = (int)ceil(max($ipLimit['retry_after'], $accLimit['retry_after']) / 60);
            http_response_code(429);
            return View::render('auth.login', ['error' => "অতিরিক্ত ভুল চেষ্টার কারণে সাময়িকভাবে লগইন ব্লক করা হয়েছে। অনুগ্রহ করে {$waitMins} মিনিট পর আবার চেষ্টা করুন।"]);
        }

        $db = new Database(require __DIR__ . '/../../config/database.php');

        $corePhone = class_exists('\\Models\\Customer') ? \Models\Customer::extractCorePhone($username) : preg_replace('/\\D/', '', $username);

        $sql = "SELECT * FROM users WHERE username = :ident_u OR email = :ident_e OR phone = :ident_p";
        $params = [
            'ident_u' => $username,
            'ident_e' => $username,
            'ident_p' => $username,
        ];
        // Only perform suffix/LIKE phone lookup when a full phone number (>=10 digits) was entered
        if (!empty($corePhone) && strlen($corePhone) >= 10) {
            $sql .= " OR phone LIKE :phone_like OR username LIKE :user_phone";
            $params['phone_like'] = '%' . $corePhone . '%';
            $params['user_phone'] = '%' . $corePhone . '%';
        }

        $stmt = $db->query($sql, $params);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Check status
            if (($user['status'] ?? 'active') === 'inactive') {
                return View::render('auth.login', ['error' => 'Your account has been deactivated. Please contact Super Admin.']);
            }

            // Clear brute-force counters on successful login
            \Core\Security::clearRateLimit('admin_login_acc', $clientIp . '|' . strtolower($username));

            if (session_status() === PHP_SESSION_NONE) session_start();
            session_regenerate_id(true);
            
            $_SESSION['user_id'] = (int)$user['id'];
            $_SESSION['role'] = $user['role'];
            $_SESSION['name'] = $user['name'];
            $_SESSION['username'] = $user['username'];

            // Cache permissions
            $_SESSION['permissions'] = Auth::userPermissions($user['id']);

            // Persist login so closing the browser does not log the user out
            Auth::persistUserLogin($user['id']);

            // If user has a matching customer profile, auto-link customer session
            if (!empty($user['phone'])) {
                try {
                    $custModel = new \Models\Customer();
                    $cust = $custModel->findByPhone($user['phone']);
                    if ($cust) {
                        $_SESSION['customer_id'] = (int)$cust['id'];
                        $_SESSION['customer_name'] = $cust['name'];
                        $_SESSION['customer_phone'] = $cust['phone'];
                        $_SESSION['customer_email'] = $cust['email'] ?? '';
                        $_SESSION['customer_address'] = $cust['address_details'] ?? '';
                        Auth::persistCustomerLogin($cust['id']);
                    }
                } catch (\Throwable $e) {}
            }

            $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';

            // Redirect based on role
            if ($user['role'] === 'delivery_man') {
                header("Location: {$base}/delivery/dashboard");
            } elseif ($user['role'] === 'agent') {
                header("Location: {$base}/agent/dashboard");
            } else {
                // Admin, Manager, Accountant, Staff go to admin dashboard
                header("Location: {$base}/admin/dashboard");
            }
            exit;
        } else {
            \Core\Security::recordRateLimitAttempt('admin_login_ip', $clientIp, 900);
            \Core\Security::recordRateLimitAttempt('admin_login_acc', $clientIp . '|' . strtolower($username), 900);
            return View::render('auth.login', ['error' => 'Invalid credentials']);
        }
    }

    public function logout() {
        Auth::clearUserLogin();
        if (session_status() === PHP_SESSION_NONE) session_start();
        session_destroy();
        $base = (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false) ? '/sodai-dorkar/public' : '';
        header("Location: {$base}/login");
        exit;
    }
}
