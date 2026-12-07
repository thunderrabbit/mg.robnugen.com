<?php

declare(strict_types=1);

// This is only run if users table is empty
// We do *not* include prepend.php because
// it would cause a circular dependency

# Extract DreamHost project root: /home/username/domain.com
preg_match('#^(/home/[^/]+/[^/]+)#', __DIR__, $matches);
include_once $matches[1] . '/classes/Mlaphp/Autoloader.php';
include_once $matches[1] . '/version.php';
// create autoloader instance and register the method with SPL
$autoloader = new \Mlaphp\Autoloader();
spl_autoload_register($autoloader->load(...));

// prepend.php makes the same check; this page runs without it.
\Version\Php::requireFloor();

// prepend.php does the same; this page runs without it. Errors go to the log
// until Config says otherwise, below.
\Security\ErrorOutput::hide();

\Startup\Session::start();
$mla_request = new \Mlaphp\Request();
// prepend.php's CSRF gate never runs here, so check the token ourselves:
// otherwise any site could create accounts in a visitor's browser.
$csrfProtect = new \Security\CSRFProtectaroo($mla_request);

try {
    $config = \Config\Loader::load($matches[1]);
} catch (\Config\EConfigInvalid $e) {
    // Names the file or key, never a value, and the path is ours: log, don't show.
    error_log("Couldn't load config: " . $e->getMessage());
    http_response_code(503);
    echo "<h1>Site unavailable</h1><p>This site is not configured yet.</p>";
    exit;
}

if ($config->display_errors) {
    \Security\ErrorOutput::show();
}

$mla_database = \Database\Base::getPDO($config);
// Check if the database exists and is accessible
$dbExistaroo = new \Database\DBExistaroo(
    config: $config,
    pdo: $mla_database,
);

$creating_admin_user = !$dbExistaroo->firstUserExistBool();

if ($mla_request->server['REQUEST_METHOD'] === 'POST' && !$csrfProtect->validateRequest()) {
    http_response_code(403);
    echo "<h1>Request rejected</h1>"
        . "<p>The form's security token was missing or has expired. "
        . "Go back, reload the page, and try again.</p>";
    exit;
}

if ($mla_request->server['REQUEST_METHOD'] === 'POST') {
    // handle form submission...
    $mla_database = \Database\Base::getPDO($config);
    $username = trim(\Field::string($mla_request->post, 'username'));
    $password = \Input\PasswordField::read($mla_request->post, 'pass');

    // Validate input
    $errors = [];
    if (empty($username)) {
        $errors[] = "Username is required.";
    } elseif (\Auth\Username::problem($username) !== '') {
        $errors[] = \Auth\Username::problem($username);
    }
    if (empty($password)) {
        $errors[] = "Password is required.";
    } else {
        // The first admin's password is held to the policy like anyone's.
        $errors = [...$errors, ...\Auth\PasswordPolicy::problems($password)];
    }

    $signup_throttle = new \Auth\SignupThrottle($mla_database);
    $signup_ip = \Field::string($mla_request->server, 'REMOTE_ADDR');
    // admit() counts this signup before the account is made, so a burst of
    // parallel signups cannot all slip in under the limit.
    if (empty($errors) && !$signup_throttle->admit($signup_ip)) {
        $errors[] = "Too many new accounts were created recently. Please try again in "
            . intdiv(\Auth\SignupThrottle::WINDOW_SECONDS, 60) . " minutes.";
    }

    // If errors, redisplay form with errors
    if (!empty($errors)) {
        echo "<h1>Registration Errors</h1><ul>";
        foreach ($errors as $e) {
            echo "<li>" . htmlspecialchars($e) . "</li>";
        }
        echo "</ul><a href=\"/\">Go back</a>";
        exit;
    }

    // Hash password
    $hash = \Auth\PasswordHash::make($password);

    try {
        $role = $creating_admin_user ? "admin" : "user";
        new \Database\UserRepository($mla_database)->create($username, $hash, $role);

        // Seed 100 trial API credits for new user
        $new_user_id = (int) $mla_database->lastInsertId();
        new \Billing\Credits($mla_database)->addTrial($new_user_id);

        // Redirect to login page with success message
        header("Location: /login/?registered=1");
        exit;
    } catch (\PDOException $e) {
        if ($e->getCode() == '23000') { // Duplicate key error
            echo "<h1>Error</h1><p>An account with that username already exists. Did you mean to <a href=\"/login/\">log in</a>?</p>";
        } else {
            echo "<h1>Error</h1><p>Registration failed. Please try again.</p>";
        }
    }

    exit;
} else {
    $is_logged_in = new \Auth\IsLoggedIn(
        $mla_database,
        $config,
        new \Database\CookieRepository($mla_database),
        new \Auth\LoginThrottle($mla_database),
        $mla_request,
    );
    $is_logged_in->resumeFromCookie();
    $page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: 0);
    $page->setTemplate("layout/welcome_base.tpl.php");
    $page->set("page_title", "Create Account - Meiso Gambare");

    // Get the inner content
    $inner_page = new \Template(config: $config, is_logged_in: $is_logged_in, csrf: $csrfProtect, admin_count: 0);
    $inner_page->setTemplate("login/register_content.tpl.php");
    $inner_page->set("csrf_field", $csrfProtect->field());
    $page->set("page_content", $inner_page->grabTheGoods());

    $page->echoToScreen();
    exit;
}
