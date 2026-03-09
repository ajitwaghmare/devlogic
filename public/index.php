<?php

/**
 * Lead Management System - Front Controller
 *
 * All HTTP requests are routed through this file.
 * Parses the URI and dispatches to the appropriate controller action.
 *
 * @package LeadManagement
 */

// ---------------------------------------------------------------
// Session configuration & startup
// ---------------------------------------------------------------
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.use_only_cookies', 1);
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.gc_maxlifetime', 1800); // 30 minutes
session_start();

// ---- Session timeout check (30 minutes of inactivity) ----
$sessionTimeout = 1800;
if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity']) > $sessionTimeout) {
    // Session expired
    $_SESSION = [];
    session_destroy();
    session_start();
    $_SESSION['flash_messages'] = [['type' => 'warning', 'message' => 'Your session has expired. Please log in again.']];
}
$_SESSION['last_activity'] = time();

// ---------------------------------------------------------------
// Security headers
// ---------------------------------------------------------------
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');

// ---------------------------------------------------------------
// Error handling: log errors, never display to users
// ---------------------------------------------------------------
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// ---------------------------------------------------------------
// Base path detection for sub-directory deployment (e.g., XAMPP)
// ---------------------------------------------------------------
$scriptName = $_SERVER['SCRIPT_NAME'];  // e.g., /php-lead-management/public/index.php
$basePath = rtrim(dirname($scriptName), '/'); // e.g., /php-lead-management/public

// If running via PHP built-in server, basePath is empty
if ($basePath === '.' || $basePath === '') {
    $basePath = '';
}

/**
 * Define BASE_URL for use in views, controllers, and templates.
 * Examples:
 *   PHP built-in server: ''
 *   XAMPP:               '/php-lead-management/public'
 */
define('BASE_URL', $basePath);

/**
 * Helper function to generate URLs with the correct base path.
 *
 * @param string $path Route path (e.g., '/leads', '/login')
 * @return string Full URL path
 */
function url(string $path = '/'): string
{
    if ($path === '/') {
        return BASE_URL . '/';
    }
    return BASE_URL . '/' . ltrim($path, '/');
}

// ---------------------------------------------------------------
// Serve static assets (CSS, JS) directly when using PHP built-in server
// ---------------------------------------------------------------
$requestUri = $_SERVER['REQUEST_URI'];
$parsedPath = parse_url($requestUri, PHP_URL_PATH);

// Strip base path from the parsed path for asset detection
$relativePath = $parsedPath;
if (BASE_URL !== '' && strpos($relativePath, BASE_URL) === 0) {
    $relativePath = substr($relativePath, strlen(BASE_URL));
}

// Check if request is for an asset
if (preg_match('#^/css/|^/js/#', $relativePath)) {
    $assetPath = __DIR__ . '/../assets' . $relativePath;
    if (file_exists($assetPath) && is_file($assetPath)) {
        $ext = pathinfo($assetPath, PATHINFO_EXTENSION);
        $mimeTypes = ['css' => 'text/css', 'js' => 'application/javascript'];
        if (isset($mimeTypes[$ext])) {
            header('Content-Type: ' . $mimeTypes[$ext]);
        }
        readfile($assetPath);
        return;
    }
}

// ---------------------------------------------------------------
// Bootstrap: load config & controllers
// ---------------------------------------------------------------
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../helpers/Flash.php';
require_once __DIR__ . '/../helpers/AuditLog.php';
require_once __DIR__ . '/../helpers/RateLimiter.php';
require_once __DIR__ . '/../helpers/AccessControl.php';
require_once __DIR__ . '/../controllers/AuthController.php';
require_once __DIR__ . '/../controllers/DashboardController.php';
require_once __DIR__ . '/../controllers/LeadController.php';
require_once __DIR__ . '/../controllers/LeadCaptureController.php';

// Database connection
$db = Database::getConnection();

// ---- Remember Me auto-login ----
AuthController::attemptRememberMe($db);

// ---------------------------------------------------------------
// Route parsing
// ---------------------------------------------------------------
$uri    = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'];

// Strip base path prefix for sub-directory deployment
if (BASE_URL !== '' && strpos($uri, BASE_URL) === 0) {
    $uri = substr($uri, strlen(BASE_URL));
    if ($uri === '' || $uri === false) {
        $uri = '/';
    }
}

// Remove trailing slash (except for root)
if ($uri !== '/' && substr($uri, -1) === '/') {
    $uri = rtrim($uri, '/');
}

// ---------------------------------------------------------------
// API routes are handled by a separate file
// ---------------------------------------------------------------
if (strpos($uri, '/api/') === 0) {
    // Make BASE_URL available in the API file
    require_once __DIR__ . '/../api/leads.php';
    return;
}

// ---------------------------------------------------------------
// Routing table
// ---------------------------------------------------------------
$authController      = new AuthController($db);
$dashboardController = new DashboardController($db);
$leadController      = new LeadController($db);
$leadCaptureController = new LeadCaptureController($db);

// Lazy-load optional controllers
$userController    = null;
$profileController = null;
$csvImportController = null;

$getUserController = function () use (&$userController, $db) {
    if (!$userController) {
        require_once __DIR__ . '/../controllers/UserController.php';
        $userController = new UserController($db);
    }
    return $userController;
};

$getProfileController = function () use (&$profileController, $db) {
    if (!$profileController) {
        require_once __DIR__ . '/../controllers/ProfileController.php';
        $profileController = new ProfileController($db);
    }
    return $profileController;
};

$getCsvImportController = function () use (&$csvImportController, $db) {
    if (!$csvImportController) {
        require_once __DIR__ . '/../controllers/CsvImportController.php';
        $csvImportController = new CsvImportController($db);
    }
    return $csvImportController;
};

$leadAssignmentController = null;
$getLeadAssignmentController = function () use (&$leadAssignmentController, $db) {
    if (!$leadAssignmentController) {
        require_once __DIR__ . '/../controllers/LeadAssignmentController.php';
        $leadAssignmentController = new LeadAssignmentController($db);
    }
    return $leadAssignmentController;
};

// Helper: extract an ID from a URI pattern like /leads/edit/5
$extractId = function (string $pattern) use ($uri): ?int {
    if (preg_match($pattern, $uri, $matches)) {
        return (int) $matches[1];
    }
    return null;
};

try {
    // ---- Public Lead Capture Routes (no auth required) ----
    if ($uri === '/lead-form' && $method === 'GET') {
        $leadCaptureController->showForm();
    } elseif ($uri === '/lead-form/submit' && $method === 'POST') {
        $leadCaptureController->submit();
    } elseif ($uri === '/lead-form/thank-you' && $method === 'GET') {
        $leadCaptureController->thankYou();
    } elseif ($uri === '/lead-form/embed.js' && $method === 'GET') {
        $leadCaptureController->embedScript();
    }
    // ---- Auth Routes (no auth required) ----
    elseif ($uri === '/login' && $method === 'GET') {
        $authController->showLogin();
    } elseif ($uri === '/login' && $method === 'POST') {
        $authController->login();
    } elseif ($uri === '/register' && $method === 'GET') {
        $authController->showRegister();
    } elseif ($uri === '/register' && $method === 'POST') {
        $authController->register();
    } elseif ($uri === '/logout') {
        $authController->logout();
    } elseif ($uri === '/forgot-password' && $method === 'GET') {
        $authController->showForgotPassword();
    } elseif ($uri === '/forgot-password' && $method === 'POST') {
        $authController->forgotPassword();
    } elseif ($uri === '/reset-password' && $method === 'GET') {
        $authController->showResetPassword();
    } elseif ($uri === '/reset-password' && $method === 'POST') {
        $authController->resetPassword();
    }
    // ---- Session Refresh (AJAX, auth required) ----
    elseif ($uri === '/session/refresh' && $method === 'POST') {
        $authController->refreshSession();
    }
    // ---- Dashboard (auth required) ----
    elseif ($uri === '/' || $uri === '/dashboard') {
        $dashboardController->index();
    }
    // ---- User Management Routes (auth required, admin only) ----
    elseif ($uri === '/users' && $method === 'GET') {
        $getUserController()->index();
    } elseif ($uri === '/users/create' && $method === 'GET') {
        $getUserController()->create();
    } elseif ($uri === '/users/store' && $method === 'POST') {
        $getUserController()->store();
    } elseif (($id = $extractId('#^/users/edit/(\d+)$#')) !== null && $method === 'GET') {
        $getUserController()->edit($id);
    } elseif (($id = $extractId('#^/users/update/(\d+)$#')) !== null && $method === 'POST') {
        $getUserController()->update($id);
    } elseif (($id = $extractId('#^/users/toggle-active/(\d+)$#')) !== null && $method === 'POST') {
        $getUserController()->toggleActive($id);
    } elseif (($id = $extractId('#^/users/delete/(\d+)$#')) !== null && $method === 'POST') {
        $getUserController()->delete($id);
    }
    // ---- Profile Routes (auth required) ----
    elseif ($uri === '/profile' && $method === 'GET') {
        $getProfileController()->index();
    } elseif ($uri === '/profile' && $method === 'POST') {
        $getProfileController()->update();
    } elseif ($uri === '/profile/change-password' && $method === 'GET') {
        $getProfileController()->showChangePassword();
    } elseif ($uri === '/profile/change-password' && $method === 'POST') {
        $getProfileController()->changePassword();
    }
    // ---- Lead Routes (auth required) ----
    elseif ($uri === '/leads' && $method === 'GET') {
        $leadController->index();
    } elseif ($uri === '/leads/create' && $method === 'GET') {
        $leadController->create();
    } elseif ($uri === '/leads/store' && $method === 'POST') {
        $leadController->store();
    } elseif (($id = $extractId('#^/leads/edit/(\d+)$#')) !== null && $method === 'GET') {
        $leadController->edit($id);
    } elseif (($id = $extractId('#^/leads/update/(\d+)$#')) !== null && $method === 'POST') {
        $leadController->update($id);
    } elseif (($id = $extractId('#^/leads/view/(\d+)$#')) !== null && $method === 'GET') {
        $leadController->view($id);
    } elseif (($id = $extractId('#^/leads/delete/(\d+)$#')) !== null && $method === 'POST') {
        $leadController->delete($id);
    } elseif ($uri === '/leads/bulk' && $method === 'POST') {
        $leadController->bulk();
    } elseif ($uri === '/leads/ajax-status' && $method === 'POST') {
        $leadController->ajaxUpdateStatus();
    }
    // ---- CSV Import Routes (auth required, leads.import permission) ----
    elseif ($uri === '/leads/import' && $method === 'GET') {
        $getCsvImportController()->index();
    } elseif ($uri === '/leads/import/upload' && $method === 'POST') {
        $getCsvImportController()->upload();
    } elseif (($id = $extractId('#^/leads/import/preview/(\d+)$#')) !== null && $method === 'GET') {
        $getCsvImportController()->preview($id);
    } elseif (($id = $extractId('#^/leads/import/process/(\d+)$#')) !== null && $method === 'POST') {
        $getCsvImportController()->process($id);
    } elseif (($id = $extractId('#^/leads/import/errors/(\d+)$#')) !== null && $method === 'GET') {
        $getCsvImportController()->downloadErrors($id);
    }
    // ---- Assignment Routes (auth required) ----
    elseif ($uri === '/assignments' && $method === 'GET') {
        $getLeadAssignmentController()->index();
    } elseif ($uri === '/assignments/unassigned' && $method === 'GET') {
        $getLeadAssignmentController()->unassigned();
    } elseif ($uri === '/assignments/assign' && $method === 'POST') {
        $getLeadAssignmentController()->assign();
    } elseif ($uri === '/assignments/bulk-assign' && $method === 'POST') {
        $getLeadAssignmentController()->bulkAssign();
    } elseif ($uri === '/assignments/reassign' && $method === 'POST') {
        $getLeadAssignmentController()->reassign();
    } elseif ($uri === '/assignments/auto-assign' && $method === 'POST') {
        $getLeadAssignmentController()->autoAssignUnassigned();
    } elseif ($uri === '/assignments/history' && $method === 'GET') {
        $getLeadAssignmentController()->history();
    } elseif (($id = $extractId('#^/assignments/history/(\d+)$#')) !== null && $method === 'GET') {
        $getLeadAssignmentController()->historyForLead($id);
    } elseif ($uri === '/assignments/rules' && $method === 'GET') {
        $getLeadAssignmentController()->rules();
    } elseif ($uri === '/assignments/rules/create' && $method === 'GET') {
        $getLeadAssignmentController()->createRule();
    } elseif ($uri === '/assignments/rules/store' && $method === 'POST') {
        $getLeadAssignmentController()->storeRule();
    } elseif (($id = $extractId('#^/assignments/rules/edit/(\d+)$#')) !== null && $method === 'GET') {
        $getLeadAssignmentController()->editRule($id);
    } elseif (($id = $extractId('#^/assignments/rules/update/(\d+)$#')) !== null && $method === 'POST') {
        $getLeadAssignmentController()->updateRule($id);
    } elseif (($id = $extractId('#^/assignments/rules/delete/(\d+)$#')) !== null && $method === 'POST') {
        $getLeadAssignmentController()->deleteRule($id);
    } elseif ($uri === '/assignments/territories' && $method === 'GET') {
        $getLeadAssignmentController()->territories();
    } elseif ($uri === '/assignments/territories/create' && $method === 'GET') {
        $getLeadAssignmentController()->createTerritory();
    } elseif ($uri === '/assignments/territories/store' && $method === 'POST') {
        $getLeadAssignmentController()->storeTerritory();
    } elseif (($id = $extractId('#^/assignments/territories/edit/(\d+)$#')) !== null && $method === 'GET') {
        $getLeadAssignmentController()->editTerritory($id);
    } elseif (($id = $extractId('#^/assignments/territories/update/(\d+)$#')) !== null && $method === 'POST') {
        $getLeadAssignmentController()->updateTerritory($id);
    } elseif (($id = $extractId('#^/assignments/territories/delete/(\d+)$#')) !== null && $method === 'POST') {
        $getLeadAssignmentController()->deleteTerritory($id);
    } elseif ($uri === '/assignments/territories/agents' && $method === 'POST') {
        $getLeadAssignmentController()->manageAgents();
    } elseif ($uri === '/assignments/capacity' && $method === 'GET') {
        $getLeadAssignmentController()->capacity();
    } elseif ($uri === '/assignments/capacity/update' && $method === 'POST') {
        $getLeadAssignmentController()->updateCapacity();
    } elseif ($uri === '/assignments/capacity/recalculate' && $method === 'POST') {
        $getLeadAssignmentController()->recalculate();
    }
    // ---- 404 Not Found ----
    else {
        http_response_code(404);
        $pageTitle = '404 - Page Not Found';
        require __DIR__ . '/../views/partials/404.php';
    }
} catch (\Exception $e) {
    error_log('Application error: ' . $e->getMessage());
    http_response_code(500);
    echo '<h1>Something went wrong</h1><p>Please try again later.</p>';
}
