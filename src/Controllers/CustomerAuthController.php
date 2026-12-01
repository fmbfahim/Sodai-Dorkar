<?php

namespace Controllers;

use Core\View;
use Core\Database;
use Core\OtpService;

class CustomerAuthController
{
    protected $db;
    protected $otpService;

    public function __construct()
    {
        $config           = require __DIR__ . '/../../config/database.php';
        $this->db         = new Database($config);
        $this->otpService = new OtpService();
        (new \Models\Customer())->ensureSchema();
    }

    // ─────────────────────────────────────────────
    // Helpers
    // ─────────────────────────────────────────────

    private function base(): string
    {
        return (strpos($_SERVER['REQUEST_URI'] ?? '', '/sodai-dorkar/public') !== false)
            ? '/sodai-dorkar/public'
            : '';
    }

    private function getSetting(string $key, string $default = ''): string
    {
        $stmt = $this->db->query("SELECT value FROM settings WHERE key_name = ?", [$key]);
        $row  = $stmt->fetch();
        return $row ? (string)$row['value'] : $default;
    }

    private function isOtpEnabled(): bool
    {
        return $this->getSetting('otp_required_signup', '0') === '1';
    }

    private function isOtpPasswordChangeEnabled(): bool
    {
        return $this->getSetting('otp_required_password_change', '0') === '1';
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_NONE) session_start();
    }

    private function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }

    // ─────────────────────────────────────────────
    // Show Auth Page (login + signup tabs)
    // ─────────────────────────────────────────────

    public function showAuth()
    {
        $this->startSession();
        \Core\Auth::restoreSessionFromCookie();
        if (isset($_SESSION['customer_id'])) {
            $base = $this->base();
            $redirect = !empty($_SESSION['cart']) ? "$base/checkout" : "$base/account";
            $this->redirect($redirect);
        }

        $stmt    = $this->db->query("SELECT * FROM areas ORDER BY name ASC");
        $areas   = $stmt->fetchAll();

        $stmt2      = $this->db->query("SELECT key_name, value FROM settings");
        $settingsRaw = $stmt2->fetchAll();
        $settings   = [];
        foreach ($settingsRaw as $s) {
            $settings[$s['key_name']] = $s['value'];
        }

        $uri = $_SERVER['REQUEST_URI'] ?? '';
        $defaultTab = (strpos($uri, 'register') !== false) ? 'signup' : 'login';

        return View::render('shop/checkout_auth', [
            'areas'    => $areas,
            'settings' => $settings,
            'error'    => $_GET['error'] ?? null,
            'tab'      => $_GET['tab'] ?? $defaultTab,
        ]);
    }

    // ─────────────────────────────────────────────
    // LOGIN
    // ─────────────────────────────────────────────

    public function login()
    {
        $phone    = trim($_POST['phone'] ?? '');
        $password = $_POST['password'] ?? '';
        $base     = $this->base();

        if (empty($phone) || empty($password)) {
            $this->redirect("$base/checkout/auth?error=missing_fields");
        }

        // Brute-Force Rate Limiting (max 8 failed attempts per 15 minutes)
        $clientIp = \Core\Security::clientIp();
        $ipLimit  = \Core\Security::checkRateLimit('cust_login_ip', $clientIp, 15, 900);
        $accLimit = \Core\Security::checkRateLimit('cust_login_acc', $clientIp . '|' . $phone, 8, 900);
        if ($ipLimit['blocked'] || $accLimit['blocked']) {
            $this->redirect("$base/checkout/auth?error=too_many_attempts");
        }

        $customerModel = new \Models\Customer();
        $customer = $customerModel->findByPhone($phone);

        if ($customer) {
            $isPasswordValid = password_verify($password, $customer['password']);
            $isPinValid      = (!empty($customer['reset_code']) && hash_equals((string)$customer['reset_code'], (string)$password));

            // If customer password failed, check if user was made an agent with this password
            if (!$isPasswordValid && !$isPinValid) {
                $core = \Models\Customer::extractCorePhone($phone);
                $stmtU = $this->db->query(
                    "SELECT * FROM users WHERE role = 'agent' AND status = 'active' AND (phone = ? OR phone LIKE ? OR username = ?) LIMIT 1",
                    [$phone, '%' . ($core && strlen($core) >= 10 ? $core : 'NONE') . '%', ($core && strlen($core) >= 10 ? 'agent_' . $core : 'NONE')]
                );
                $agentUser = $stmtU->fetch();
                if ($agentUser && password_verify($password, $agentUser['password'])) {
                    $isPasswordValid = true;
                    // Sync password back to customer record
                    try {
                        $this->db->query("UPDATE customers SET password = ?, agent_user_id = ? WHERE id = ?", [
                            password_hash($password, PASSWORD_DEFAULT),
                            $agentUser['id'],
                            $customer['id']
                        ]);
                    } catch (\Throwable $e) {}
                }
            }

            if ($isPasswordValid || $isPinValid) {
                \Core\Security::clearRateLimit('cust_login_acc', $clientIp . '|' . $phone);
                $this->startSession();
                session_regenerate_id(true);
                $_SESSION['customer_id']      = (int)$customer['id'];
                $_SESSION['customer_name']    = $customer['name'];
                $_SESSION['customer_phone']   = $customer['phone'] ?? '';
                $_SESSION['customer_email']   = $customer['email'] ?? '';
                $_SESSION['customer_address'] = $customer['address_details'] ?? '';
                \Core\Auth::persistCustomerLogin($customer['id']);

                // Auto-link and initialize Agent session if this customer has agent access
                $agentUser = \Core\Auth::getAgentForCurrentCustomer();
                if ($agentUser) {
                    \Core\Auth::persistUserLogin($agentUser['id']);
                }

                if ($isPinValid) {
                    $this->redirect("$base/checkout/reset-password");
                }

                $redirect = $_POST['redirect'] ?? $_GET['redirect'] ?? null;
                if (!$redirect || !\Core\Security::isSafeSameOriginUrl((string)$redirect)) {
                    // Prevent open redirects; only allow same-origin targets
                    $redirect = !empty($_SESSION['cart']) ? "$base/checkout" : "$base/account";
                }
                $this->redirect($redirect);
            }
        } else {
            // If not found in customers table, check if registered directly as an agent in users table
            $core = \Models\Customer::extractCorePhone($phone);
            $stmtU = $this->db->query(
                "SELECT * FROM users WHERE role = 'agent' AND status = 'active' AND (phone = ? OR phone LIKE ? OR username = ?) LIMIT 1",
                [$phone, '%' . ($core && strlen($core) >= 10 ? $core : 'NONE') . '%', ($core && strlen($core) >= 10 ? 'agent_' . $core : 'NONE')]
            );
            $agentUser = $stmtU->fetch();

            if ($agentUser && password_verify($password, $agentUser['password'])) {
                \Core\Security::clearRateLimit('cust_login_acc', $clientIp . '|' . $phone);
                $uniqueCode = 'CUST' . time() . rand(10, 99);
                try {
                    $this->db->query(
                        "INSERT INTO customers (unique_code, name, phone, password, status, otp_verified, agent_user_id) VALUES (?, ?, ?, ?, 'active', 1, ?)",
                        [$uniqueCode, $agentUser['name'], $agentUser['phone'] ?: $phone, $agentUser['password'], $agentUser['id']]
                    );
                    $newCustId = $this->db->getConnection()->lastInsertId();
                    $customer = $customerModel->find($newCustId);
                } catch (\Throwable $e) {}

                $this->startSession();
                session_regenerate_id(true);

                if (!empty($customer)) {
                    $_SESSION['customer_id']      = (int)$customer['id'];
                    $_SESSION['customer_name']    = $customer['name'];
                    $_SESSION['customer_phone']   = $customer['phone'] ?? '';
                    $_SESSION['customer_email']   = $customer['email'] ?? '';
                    $_SESSION['customer_address'] = $customer['address_details'] ?? '';
                    \Core\Auth::persistCustomerLogin($customer['id']);
                }

                $_SESSION['user_id'] = (int)$agentUser['id'];
                $_SESSION['role'] = 'agent';
                $_SESSION['name'] = $agentUser['name'];
                $_SESSION['username'] = $agentUser['username'];
                $_SESSION['permissions'] = \Core\Auth::userPermissions($agentUser['id']);
                \Core\Auth::persistUserLogin($agentUser['id']);

                $this->redirect("$base/agent/dashboard");
            }
        }

        \Core\Security::recordRateLimitAttempt('cust_login_ip', $clientIp, 900);
        \Core\Security::recordRateLimitAttempt('cust_login_acc', $clientIp . '|' . $phone, 900);
        $this->redirect("$base/checkout/auth?error=invalid_credentials");
    }

    // ─────────────────────────────────────────────
    // AJAX: Check if phone already registered
    // ─────────────────────────────────────────────

    public function checkPhone()
    {
        $phone = trim($_POST['phone'] ?? '');
        header('Content-Type: application/json');
        if (empty($phone)) {
            echo json_encode(['success' => false, 'message' => 'ফোন নম্বর আবশ্যক']);
            exit;
        }

        $core = \Models\Customer::extractCorePhone($phone);
        if (!$core) {
            echo json_encode([
                'success' => false, 
                'message' => 'সঠিক ১১ সংখ্যার মোবাইল নম্বর লিখুন (যেমন: 017XXXXXXXX)'
            ]);
            exit;
        }

        $customerModel = new \Models\Customer();
        $exists = (bool)$customerModel->findByPhone($phone);

        echo json_encode([
            'success'    => true,
            'exists'     => $exists,
            'phone'      => $phone,
            'core_phone' => $core,
            'message'    => $exists ? 'এই নম্বরে ইতিমধ্যে অ্যাকাউন্ট রয়েছে।' : 'নম্বরটি ব্যবহারযোগ্য।'
        ]);
        exit;
    }

    // ─────────────────────────────────────────────
    // AJAX: Send OTP for Step-by-Step Signup
    // ─────────────────────────────────────────────

    public function sendSignupOtp()
    {
        $this->startSession();
        $phone = trim($_POST['phone'] ?? '');
        header('Content-Type: application/json');

        $core = \Models\Customer::extractCorePhone($phone);
        if (!$core) {
            echo json_encode(['success' => false, 'message' => 'সঠিক ১১ সংখ্যার মোবাইল নম্বর লিখুন (যেমন: 017XXXXXXXX)']);
            exit;
        }

        // Check duplicate phone across all DB formats
        $customerModel = new \Models\Customer();
        if ($customerModel->findByPhone($phone)) {
            echo json_encode([
                'success' => false, 
                'exists'  => true, 
                'message' => 'এই নম্বরে ইতিমধ্যে একটি অ্যাকাউন্ট তৈরি করা আছে। অনুগ্রহ করে লগইন করুন।'
            ]);
            exit;
        }

        try {
            $formattedPhone = \Models\Customer::formatWithCountryCode($phone);
            $res = $this->otpService->generateForPending($core);
            $_SESSION['pending_signup_phone'] = $formattedPhone;

            echo json_encode([
                'success' => true,
                'message' => 'আপনার মোবাইল নম্বরে ৬-ডিজিটের ওটিপি কোড পাঠানো হয়েছে।',
                'phone'   => $core
            ]);
            exit;
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'ওটিপি পাঠাতে সমস্যা হয়েছে: ' . $e->getMessage()]);
            exit;
        }
    }

    // ─────────────────────────────────────────────
    // AJAX: Verify OTP for Step-by-Step Signup
    // ─────────────────────────────────────────────

    public function verifySignupOtp()
    {
        $this->startSession();
        $phone = trim($_POST['phone'] ?? '');
        $code  = trim($_POST['otp_code'] ?? '');
        header('Content-Type: application/json');

        $core = \Models\Customer::extractCorePhone($phone);
        if (!$core || empty($code)) {
            echo json_encode(['success' => false, 'message' => 'ফোন নম্বর এবং ওটিপি কোড আবশ্যক']);
            exit;
        }

        $valid = $this->otpService->verify($core, $code, true) || $this->otpService->verify($phone, $code, true);
        if ($valid) {
            $_SESSION['otp_phone_verified'] = $core;
            $_SESSION['otp_phone_verified_formatted'] = \Models\Customer::formatWithCountryCode($phone);
            echo json_encode([
                'success' => true,
                'message' => 'ওটিপি সফলভাবে যাচাইকৃত হয়েছে।'
            ]);
            exit;
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'ভুল ওটিপি কোড অথবা কোডের মেয়াদ শেষ হয়ে গেছে!'
            ]);
            exit;
        }
    }

    // ─────────────────────────────────────────────
    // AJAX: Resend OTP for Step-by-Step Signup
    // ─────────────────────────────────────────────

    public function resendSignupOtp()
    {
        $this->startSession();
        $phone = trim($_POST['phone'] ?? ($_SESSION['pending_signup_phone'] ?? ''));
        header('Content-Type: application/json');

        $core = \Models\Customer::extractCorePhone($phone);
        if (!$core) {
            echo json_encode(['success' => false, 'message' => 'নম্বর পাওয়া যায়নি']);
            exit;
        }

        try {
            $this->otpService->generateForPending($core);
            echo json_encode([
                'success' => true,
                'message' => 'নতুন ওটিপি কোড পুনরায় পাঠানো হয়েছে।'
            ]);
            exit;
        } catch (\Throwable $e) {
            echo json_encode(['success' => false, 'message' => 'পুনরায় ওটিপি পাঠাতে ব্যর্থ হয়েছে']);
            exit;
        }
    }

    // ─────────────────────────────────────────────
    // SIGNUP – Step 1 & Wizard Submission
    // ─────────────────────────────────────────────

    public function signup()
    {
        $this->startSession();
        $base = $this->base();
        $isAjax = (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest')
            || (isset($_POST['is_ajax']) && $_POST['is_ajax'] == '1');

        $name           = trim($_POST['name'] ?? '');
        $phone          = trim($_POST['phone'] ?? '');
        $email          = trim($_POST['email'] ?? '') ?: null;
        $password       = $_POST['password'] ?? '';
        $areaId         = !empty($_POST['area_id']) ? intval($_POST['area_id']) : null;
        $zoneId         = !empty($_POST['zone_id']) ? intval($_POST['zone_id']) : null;
        $pointId        = !empty($_POST['point_id']) ? intval($_POST['point_id']) : null;
        $addressDetails = trim($_POST['address'] ?? '');
        $otpCode        = trim($_POST['otp_code'] ?? '');

        $core = \Models\Customer::extractCorePhone($phone);

        // Validate required fields
        if (empty($name) || !$core || empty($password)) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'নাম, সঠিক মোবাইল নম্বর এবং পাসওয়ার্ড পূরণ করা আবশ্যক!']);
                exit;
            }
            $this->redirect("$base/checkout/auth?error=missing_fields&tab=signup");
        }

        // Check duplicate phone across all representations
        $customerModel = new \Models\Customer();
        if ($customerModel->findByPhone($phone)) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'এই নম্বরে ইতিমধ্যে একটি অ্যাকাউন্ট তৈরি করা আছে।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?error=phone_exists&tab=signup");
        }

        // If OTP required: ensure OTP verification happened
        if ($this->isOtpEnabled()) {
            $isVerified = (isset($_SESSION['otp_phone_verified']) && $_SESSION['otp_phone_verified'] === $core)
                       || (isset($_SESSION['otp_phone_verified']) && $_SESSION['otp_phone_verified'] === $phone);
            if (!$isVerified && !empty($otpCode)) {
                $isVerified = $this->otpService->verify($core, $otpCode, true) || $this->otpService->verify($phone, $otpCode, true);
            }

            if (!$isVerified) {
                if ($isAjax) {
                    header('Content-Type: application/json');
                    echo json_encode(['success' => false, 'message' => 'ওটিপি ভেরিফিকেশন সম্পন্ন হয়নি বা কোডটি সঠিক নয়!']);
                    exit;
                }
                $this->redirect("$base/checkout/auth?error=otp_required&tab=signup");
            }
        }

        // Format phone with country code when saving
        $savedPhone = \Models\Customer::formatWithCountryCode($phone);

        // Create customer directly
        $this->createCustomer($name, $savedPhone, $email, $password, $areaId, $zoneId, $pointId, $addressDetails);
        unset($_SESSION['otp_phone_verified'], $_SESSION['otp_phone_verified_formatted'], $_SESSION['pending_signup_phone'], $_SESSION['signup_pending']);

        $redirect = $_POST['redirect'] ?? $_GET['redirect'] ?? "$base/checkout";

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'success'  => true,
                'message'  => 'অভিনন্দন! আপনার অ্যাকাউন্ট সফলভাবে তৈরি হয়েছে।',
                'redirect' => $redirect
            ]);
            exit;
        }

        $this->redirect($redirect);
    }

    // ─────────────────────────────────────────────
    // SIGNUP – OTP Verify page
    // ─────────────────────────────────────────────

    public function showOtpVerify()
    {
        $this->startSession();
        $base    = $this->base();
        $purpose = $_GET['purpose'] ?? 'signup';
        $phone   = $_GET['phone'] ?? '';

        // If no pending data for signup, redirect back
        if ($purpose === 'signup' && empty($_SESSION['signup_pending'])) {
            $this->redirect("$base/checkout/auth?tab=signup");
        }
        if ($purpose === 'password_change' && empty($_SESSION['customer_id'])) {
            $this->redirect("$base/checkout/auth");
        }

        $stmt2      = $this->db->query("SELECT key_name, value FROM settings");
        $settingsRaw = $stmt2->fetchAll();
        $settings   = [];
        foreach ($settingsRaw as $s) $settings[$s['key_name']] = $s['value'];

        return View::render('shop/otp_verify', [
            'purpose'  => $purpose,
            'phone'    => $phone,
            'settings' => $settings,
            'error'    => $_GET['error'] ?? null,
        ]);
    }

    // ─────────────────────────────────────────────
    // SIGNUP – Step 2: Verify OTP and complete registration
    // ─────────────────────────────────────────────

    public function verifyOtp()
    {
        $this->startSession();
        $base    = $this->base();
        $purpose = $_POST['purpose'] ?? 'signup';
        $phone   = trim($_POST['phone'] ?? '');
        $code    = trim($_POST['otp_code'] ?? '');

        if (empty($phone) || empty($code)) {
            $this->redirect("$base/checkout/otp-verify?purpose=$purpose&phone=" . urlencode($phone) . "&error=missing_code");
        }

        // ── Signup OTP verify ──────────────────────────────────
        if ($purpose === 'signup') {
            if (empty($_SESSION['signup_pending'])) {
                $this->redirect("$base/checkout/auth?tab=signup");
            }

            $valid = $this->otpService->verify($phone, $code, true);
            if (!$valid) {
                $this->redirect("$base/checkout/otp-verify?purpose=signup&phone=" . urlencode($phone) . "&error=invalid_otp");
            }

            $d = $_SESSION['signup_pending'];
            unset($_SESSION['signup_pending']);

            $this->createCustomer(
                $d['name'], $d['phone'], $d['email'], $d['password'],
                $d['area_id'], $d['zone_id'], $d['point_id'], $d['address_details']
            );

            $redirect = $d['redirect'] ?? "$base/checkout";
            $this->redirect($redirect);
        }

        // ── Password-change OTP verify ─────────────────────────
        if ($purpose === 'password_change') {
            if (empty($_SESSION['customer_id'])) {
                $this->redirect("$base/checkout/auth");
            }

            $customerId = $_SESSION['customer_id'];
            $stmt = $this->db->query("SELECT phone FROM customers WHERE id = ?", [$customerId]);
            $row  = $stmt->fetch();

            if (!$row || $row['phone'] !== $phone) {
                $this->redirect("$base/checkout/otp-verify?purpose=password_change&phone=" . urlencode($phone) . "&error=phone_mismatch");
            }

            $valid = $this->otpService->verify($phone, $code);
            if (!$valid) {
                $this->redirect("$base/checkout/otp-verify?purpose=password_change&phone=" . urlencode($phone) . "&error=invalid_otp");
            }

            // Mark OTP verified in session so password-change form can proceed
            $_SESSION['otp_pwd_change_verified'] = true;
            $this->redirect("$base/account/change-password");
        }

        $this->redirect("$base/checkout/auth");
    }

    // ─────────────────────────────────────────────
    // RESEND OTP
    // ─────────────────────────────────────────────

    public function resendOtp()
    {
        $this->startSession();
        $base    = $this->base();
        $purpose = $_POST['purpose'] ?? 'signup';
        $phone   = trim($_POST['phone'] ?? '');

        if (empty($phone)) {
            $this->redirect("$base/checkout/auth");
        }

        if ($purpose === 'signup') {
            $this->otpService->generateForPending($phone);
        } else {
            $this->otpService->generate($phone);
        }

        $this->redirect("$base/checkout/otp-verify?purpose=$purpose&phone=" . urlencode($phone) . "&resent=1");
    }

    // ─────────────────────────────────────────────
    // Initiate OTP for password change
    // ─────────────────────────────────────────────

    public function initiatePasswordChangeOtp()
    {
        $this->startSession();
        $base = $this->base();

        if (empty($_SESSION['customer_id'])) {
            $this->redirect("$base/checkout/auth");
        }

        $customerId = $_SESSION['customer_id'];
        $stmt       = $this->db->query("SELECT phone FROM customers WHERE id = ?", [$customerId]);
        $row        = $stmt->fetch();

        if (!$row) {
            $this->redirect("$base/account/change-password?error=not_found");
        }

        $phone = $row['phone'];
        $this->otpService->generate($phone);
        $this->redirect("$base/checkout/otp-verify?purpose=password_change&phone=" . urlencode($phone));
    }

    // ─────────────────────────────────────────────
    // Forgot Password & Reset Flow
    // ─────────────────────────────────────────────

    public function showForgotPassword()
    {
        $this->startSession();
        if (isset($_SESSION['customer_id'])) {
            $this->redirect($this->base() . '/account/change-password');
        }

        $stmt    = $this->db->query("SELECT * FROM areas ORDER BY name ASC");
        $areas   = $stmt->fetchAll();

        $stmt2       = $this->db->query("SELECT key_name, value FROM settings");
        $settingsRaw = $stmt2->fetchAll();
        $settings    = [];
        foreach ($settingsRaw as $s) {
            $settings[$s['key_name']] = $s['value'];
        }

        return View::render('shop/checkout_auth', [
            'areas'    => $areas,
            'settings' => $settings,
            'error'    => $_GET['error'] ?? null,
            'tab'      => 'forgot',
        ]);
    }

    public function sendForgotPasswordOtp()
    {
        $this->startSession();
        $base  = $this->base();
        $phone = trim($_POST['phone'] ?? '');

        $corePhone = \Models\Customer::extractCorePhone($phone);
        $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        if (!$corePhone) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'সঠিক ১১ সংখ্যার মোবাইল নম্বর প্রবেশ করান।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=invalid_phone");
        }

        // Check if customer exists with this phone across all representations
        $customerModel = new \Models\Customer();
        $customer = $customerModel->findByPhone($phone);

        if (!$customer) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'এই মোবাইল নম্বরে কোনো অ্যাকাউন্ট খুঁজে পাওয়া যায়নি। দয়া করে রেজিস্ট্রেশন করুন।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=account_not_found");
        }

        $customerPhone = $customer['phone'];
        $otpRes = $this->otpService->generate($customerPhone);

        $_SESSION['forgot_password_phone'] = $customerPhone;
        $_SESSION['forgot_password_step']  = 'otp';

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'status'  => 'success',
                'message' => 'আপনার মোবাইলে ৬-সংখ্যার ভেরিফিকেশন কোড (OTP) পাঠানো হয়েছে।',
                'phone'   => $customerPhone,
                'debug_code' => (!empty($otpRes['code']) && empty($otpRes['sent'])) ? $otpRes['code'] : null
            ]);
            exit;
        }

        $this->redirect("$base/checkout/auth?tab=forgot&step=otp&phone=" . urlencode($customerPhone));
    }

    public function resetPassword()
    {
        $this->startSession();
        $base = $this->base();

        $phone           = trim($_POST['phone'] ?? ($_SESSION['forgot_password_phone'] ?? ''));
        $otp             = trim($_POST['otp'] ?? '');
        $newPassword     = $_POST['new_password'] ?? '';
        $confirmPassword = $_POST['confirm_password'] ?? '';

        $corePhone = \Models\Customer::extractCorePhone($phone);
        $isAjax = (isset($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest');

        if (!$corePhone || empty($otp) || empty($newPassword)) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'সবগুলো প্রয়োজনীয় ঘর পূরণ করুন।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=missing_fields");
        }

        if (strlen($newPassword) < 6) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'নতুন পাসওয়ার্ড কমপক্ষে ৬ অক্ষরের হতে হবে।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=short_password");
        }

        if ($newPassword !== $confirmPassword) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'উভয় পাসওয়ার্ড হুবহু এক হতে হবে।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=password_mismatch");
        }

        // Verify Customer
        $customerModel = new \Models\Customer();
        $customer = $customerModel->findByPhone($phone);

        if (!$customer) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'কাস্টমার অ্যাকাউন্ট পাওয়া যায়নি।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=account_not_found");
        }

        $verified = $this->otpService->verify($customer['phone'], $otp, true);
        if (!$verified && $corePhone) {
            $verified = $this->otpService->verify($corePhone, $otp, true);
        }
        if (!$verified) {
            $verified = $this->otpService->verify($customer['phone'], $otp, false);
        }

        if (!$verified) {
            if ($isAjax) {
                header('Content-Type: application/json');
                echo json_encode(['status' => 'error', 'message' => 'ভুল ভেরিফিকেশন কোড (OTP) বা কোডের মেয়াদ শেষ হয়ে গেছে।']);
                exit;
            }
            $this->redirect("$base/checkout/auth?tab=forgot&error=invalid_otp");
        }

        // Hash and update password
        $hashedPassword = password_hash($newPassword, PASSWORD_DEFAULT);
        $this->db->query(
            "UPDATE customers SET password = ?, otp_code = NULL, otp_expiry = NULL, otp_verified = 1 WHERE id = ?",
            [$hashedPassword, $customer['id']]
        );

        // Auto-login customer
        session_regenerate_id(true);
        $_SESSION['customer_id']      = (int)$customer['id'];
        $_SESSION['customer_name']    = $customer['name'];
        $_SESSION['customer_phone']   = $customer['phone'] ?? '';
        $_SESSION['customer_email']   = $customer['email'] ?? '';
        $_SESSION['customer_address'] = $customer['address_details'] ?? '';
        \Core\Auth::persistCustomerLogin($customer['id']);
        unset($_SESSION['forgot_password_phone'], $_SESSION['forgot_password_step']);

        if ($isAjax) {
            header('Content-Type: application/json');
            echo json_encode([
                'status'   => 'success',
                'message'  => 'পাসওয়ার্ড সফলভাবে পরিবর্তন করা হয়েছে এবং আপনি সফলভাবে লগইন হয়েছেন!',
                'redirect' => !empty($_SESSION['cart']) ? "$base/checkout" : "$base/account"
            ]);
            exit;
        }

        $this->redirect(!empty($_SESSION['cart']) ? "$base/checkout" : "$base/account");
    }

    public function showResetPassword()
    {
        return $this->showForgotPassword();
    }

    public function updatePassword()
    {
        return $this->resetPassword();
    }

    // ─────────────────────────────────────────────
    // Firebase / OTP phone login (legacy mock)
    // ─────────────────────────────────────────────

    public function firebaseLogin()
    {
        $base  = $this->base();
        $phone = trim($_POST['phone'] ?? '');

        if (empty($phone)) {
            $this->redirect("$base/checkout/auth?error=invalid_credentials");
        }

        $customerModel = new \Models\Customer();
        $customer = $customerModel->findByPhone($phone);

        $this->startSession();
        if ($customer) {
            session_regenerate_id(true);
            $_SESSION['customer_id']      = (int)$customer['id'];
            $_SESSION['customer_name']    = $customer['name'];
            $_SESSION['customer_phone']   = $customer['phone'] ?? '';
            $_SESSION['customer_email']   = $customer['email'] ?? '';
            $_SESSION['customer_address'] = $customer['address_details'] ?? '';
            \Core\Auth::persistCustomerLogin($customer['id']);
            $this->redirect("$base/checkout");
        }

        $this->redirect("$base/checkout/auth?error=create_account_first");
    }

    // ─────────────────────────────────────────────
    // Logout
    // ─────────────────────────────────────────────

    public function logout()
    {
        \Core\Auth::clearCustomerLogin();
        $this->startSession();
        unset(
            $_SESSION['customer_id'],
            $_SESSION['customer_name'],
            $_SESSION['customer_phone'],
            $_SESSION['customer_email'],
            $_SESSION['customer_address']
        );
        $this->redirect($this->base() . '/');
    }

    // ─────────────────────────────────────────────
    // Private: Create Customer Row + Login
    // ─────────────────────────────────────────────

    private function createCustomer(
        string  $name,
        string  $phone,
        ?string $email,
        string  $password,
        mixed   $areaId,
        mixed   $zoneId,
        mixed   $pointId,
        string  $addressDetails
    ): void {
        $phone          = \Models\Customer::formatWithCountryCode($phone) ?? trim($phone);
        $hashedPassword = password_hash($password, PASSWORD_DEFAULT);
        $uniqueCode     = 'CUST' . time() . rand(10, 99);

        if ($pointId === 'other') {
            $pointId = null;
        }

        // Proactively ensure schema columns exist
        (new \Models\Customer())->ensureSchema();

        // Inspect existing columns in customers table
        try {
            $colsStmt = $this->db->query("SHOW COLUMNS FROM customers");
            $cols = $colsStmt ? $colsStmt->fetchAll(\PDO::FETCH_COLUMN) : [];
        } catch (\Throwable $e) {
            $cols = [];
        }

        $fields = ['unique_code', 'name', 'phone'];
        $placeholders = ['?', '?', '?'];
        $values = [$uniqueCode, $name, $phone];

        if (empty($cols) || in_array('email', $cols)) {
            $fields[] = 'email';
            $placeholders[] = '?';
            $values[] = $email ?: null;
        }
        if (empty($cols) || in_array('password', $cols)) {
            $fields[] = 'password';
            $placeholders[] = '?';
            $values[] = $hashedPassword;
        }
        if (empty($cols) || in_array('area_id', $cols)) {
            $fields[] = 'area_id';
            $placeholders[] = '?';
            $values[] = $areaId;
        }
        if (empty($cols) || in_array('zone_id', $cols)) {
            $fields[] = 'zone_id';
            $placeholders[] = '?';
            $values[] = $zoneId;
        }
        if (empty($cols) || in_array('point_id', $cols)) {
            $fields[] = 'point_id';
            $placeholders[] = '?';
            $values[] = $pointId;
        }
        if (empty($cols) || in_array('address_details', $cols)) {
            $fields[] = 'address_details';
            $placeholders[] = '?';
            $values[] = $addressDetails;
        }
        if (!empty($cols) && in_array('otp_verified', $cols)) {
            $fields[] = 'otp_verified';
            $placeholders[] = '?';
            $values[] = 1;
        }

        $sql = "INSERT INTO customers (" . implode(', ', $fields) . ") VALUES (" . implode(', ', $placeholders) . ")";
        $this->db->query($sql, $values);

        $customerId = $this->db->getConnection()->lastInsertId();

        $this->startSession();
        session_regenerate_id(true);
        $_SESSION['customer_id']      = (int)$customerId;
        $_SESSION['customer_name']    = $name;
        $_SESSION['customer_phone']   = $phone;
        $_SESSION['customer_email']   = $email ?? '';
        $_SESSION['customer_address'] = $addressDetails;
        \Core\Auth::persistCustomerLogin($customerId);
    }
}
