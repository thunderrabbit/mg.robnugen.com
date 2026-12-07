<?php

/**
 * This file tries to simplify knowing if user is logged in.
 *
 *
 */

declare(strict_types=1);

namespace Auth;

class IsLoggedIn
{
    private int $who_is_logged_in = 0;

    private string $loggedInUsername = 'YUNOset?'; // default value, should be overwritten if user is logged in
    private readonly string $log_file_path;

    public function __construct(
        private readonly \PDO $di_pdo,
        private readonly \Config\Settings $di_config,
        private readonly \Database\CookieRepository $di_cookies,
        private readonly LoginThrottle $di_throttle,
        private readonly \Mlaphp\Request $di_request,
    ) {
        // Set log file path to project root (parent of wwwroot)
        $this->log_file_path = $di_config->app_path . '/auth_log.txt';
    }

    private function logAuth(string $message): void
    {
        $timestamp = date('Y-m-d H:i:s');
        $log_entry = "[{$timestamp}] {$message}\n";
        file_put_contents($this->log_file_path, $log_entry, FILE_APPEND);
    }

    /**
     * Who is this request from? Runs on EVERY request (prepend.php). Its only
     * write is, at most hourly, stamping last_access for /profile/devices/.
     * It never looks at credentials: that is attemptPasswordLogin()'s job,
     * and only the login page calls that.
     */
    public function resumeFromCookie(): void
    {
        $cookie = \Field::string($this->di_request->cookie, $this->cookieName());
        if ($cookie === '') {
            return;
        }

        $found_user_id = $this->getUserIdForCookieInDatabase(
            cookie: $cookie,
            user_agent: \Field::string($this->di_request->server, 'HTTP_USER_AGENT')
        );
        if ($found_user_id <= 0) {
            $current_ip = \Field::string($this->di_request->server, 'REMOTE_ADDR', 'unknown');
            $this->logAuth("user_id: N/A, IP: {$current_ip} - Cookie validation FAILED");
            $this->killCookie();
            return;
        }

        $this->di_cookies->touch(hash('sha256', $cookie));
        $this->who_is_logged_in = $found_user_id;
        $this->setUsernameOfLoggedInID($found_user_id);
    }

    /**
     * Password login. Called by /login/ on POST and nowhere else, so a stray
     * username/pass pair in some other form is just data, and a wrong
     * password can no longer log a user out of an unrelated page.
     *
     * BadCredentials has no side effects; the caller shows one generic
     * message for it so a guesser cannot learn which usernames exist.
     */
    public function attemptPasswordLogin(
        string $username,
        #[\SensitiveParameter] string $password,
    ): LoginResult {
        $current_ip = \Field::string($this->di_request->server, 'REMOTE_ADDR', 'unknown');
        // Only plain ASCII can name an account (Auth\Username). Anything else
        // is refused before the lookup, where the accent-insensitive collation
        // would match "ádmin" to "admin" under a throttle bucket of its own.
        // It still counts against the IP. The raw value never reaches the log,
        // where a newline in it could forge lines.
        if (!Username::isValid($username)) {
            $this->di_throttle->recordFailure('', $current_ip);
            $this->logAuth("user_id: N/A, IP: {$current_ip} - Password login FAILED (username not ASCII)");
            return LoginResult::BadCredentials;
        }

        // admit() counts this attempt as a failure before anything else, so
        // parallel guesses cannot slip past the limit together. A correct
        // password clears it again below.
        if (!$this->di_throttle->admit($username, $current_ip)) {
            // Do not even look at the password: a throttled guess must cost
            // the attacker nothing in information and us nothing in bcrypt.
            $this->logAuth("user_id: N/A, IP: {$current_ip} - Password login THROTTLED (username: {$username})");
            return LoginResult::Throttled;
        }

        $user_id = $this->checkPHPHashedPassword($username, $password);
        if ($user_id <= 0) {
            // The failure admit() recorded stands.
            $this->logAuth("user_id: N/A, IP: {$current_ip} - Password login FAILED (username: {$username})");
            return LoginResult::BadCredentials;
        }

        $this->di_throttle->clearFailures($username);

        $this->logAuth("user_id: {$user_id}, IP: {$current_ip} - Password login SUCCESS");
        $this->establishSession($user_id);
        return LoginResult::Success;
    }

    /**
     * The one way to become logged in. EVERY authentication path (password
     * today; whatever comes next) must end by calling this and nothing else,
     * so no path can skip the fixation guard or end up with different
     * persistence from the others.
     */
    private function establishSession(int $user_id): void
    {
        // Fresh privilege level, fresh session id (fixation guard): a
        // pre-set session id must not survive the authentication boundary.
        session_regenerate_id(true);
        // regenerate_id keeps the session data, so a CSRF token minted (or
        // fixated) before login would survive it. Drop it; prepend.php mints
        // a fresh one on the next request.
        if (isset($this->di_request->session)) {
            unset($this->di_request->session['csrf_token']);
        }
        $this->setAutoLoginCookie($user_id);
        $this->who_is_logged_in = $user_id;
        $this->setUsernameOfLoggedInID($user_id);
    }

    private string $siteTitle = '';
    private string $siteSubtitle = '';

    private function setUsernameOfLoggedInID(int $user_id): void
    {
        if ($user_id <= 0) {
            return;
        }
        // Change from setUsernameOfLoggedInID to loadUserData effectively

        // Fetch username and settings
        $sql = "
            SELECT u.username, s.site_title, s.site_subtitle
            FROM users u
            LEFT JOIN user_settings s ON u.user_id = s.user_id
            WHERE u.user_id = ?
            LIMIT 1
        ";
        $stmt = $this->di_pdo->prepare($sql);
        $stmt->execute([$user_id]);
        $row = \Database\Rows::all($stmt->fetchAll(\PDO::FETCH_ASSOC))[0] ?? null;

        if ($row !== null) {
            $this->loggedInUsername = \Database\RowValue::stringOrNull($row, 'username') ?? 'ummmmmm wtf';
            $this->siteTitle = \Database\RowValue::stringOrNull($row, 'site_title') ?? '';
            $this->siteSubtitle = \Database\RowValue::stringOrNull($row, 'site_subtitle') ?? '';
        }
    }

    public function getLoggedInUsername(): string
    {
        return $this->loggedInUsername;
    }

    public function getSiteTitle(): string
    {
        return !empty($this->siteTitle) ? $this->siteTitle : 'Meiso Gambare';
    }

    public function getSiteSubtitle(): string
    {
        // NOTE: We don't have access to SEMVER constant here cleanly unless global,
        // but typically this is used in templates where SEMVER is available.
        // For the default, we return the text without version, let template handle version if needed?
        // Proposal said: "Your simple meditation timer"
        return !empty($this->siteSubtitle) ? $this->siteSubtitle : 'Your simple meditation timer';
    }

    public function getUserRole(): string
    {
        if ($this->who_is_logged_in <= 0) {
            return '';
        }

        $stmt = $this->di_pdo->prepare("SELECT `role` FROM `users` WHERE `user_id` = ? LIMIT 1");
        $stmt->execute([$this->who_is_logged_in]);
        $row = \Database\Rows::all($stmt->fetchAll(\PDO::FETCH_ASSOC))[0] ?? null;

        if ($row !== null) {
            return \Database\RowValue::stringOrNull($row, 'role') ?? '';
        }
        return '';
    }

    public function isAdmin(): bool
    {
        return $this->getUserRole() === 'admin';
    }

    public function isPaid(): bool
    {
        return $this->getUserRole() === 'paid';
    }

    private function setAutoLoginCookie(int $user_id): void
    {
        $cookie = \Utilities::randomString(32);

        // Store only the SHA-256 of the token: a leaked DB dump or backup must
        // not contain ready-to-use session tokens. The browser holds the
        // plaintext; lookups hash the presented value. The row carries its own
        // expires_at, so the lifetime is enforced here and not only by the browser.
        $this->di_cookies->issue(
            user_id: $user_id,
            cookie_hash: hash('sha256', $cookie),
            user_agent_md5: md5(\Field::string($this->di_request->server, 'HTTP_USER_AGENT')),
            lifetime_seconds: $this->di_config->cookie_lifetime,
            user_agent: \Field::string($this->di_request->server, 'HTTP_USER_AGENT'),
        );

        $cookie_options = \Auth\CookieOptions::build(
            time() + $this->di_config->cookie_lifetime // 30 days
        );
        setcookie($this->cookieName(), $cookie, $cookie_options);
    }



    /**
     * @return array<mixed> The user_id and password_hash row, or [] when no such user
     */
    private function getIDandPHPHashedPasswordForUsername(string $username): array
    {
        // get password hash
        $stmt = $this->di_pdo->prepare("SELECT `user_id`, `password_hash` FROM `users` WHERE LOWER(`username`) = LOWER(?) LIMIT 1");
        $stmt->execute([$username]);

        return \Database\Rows::all($stmt->fetchAll(\PDO::FETCH_ASSOC))[0] ?? [];
    }
    /**
     * Looks up hashed password for username, and checks it against the password provided
     * @param $username
     * @param $password
     * @return int The user_id, or 0 when the password doesn't match
     */
    private function checkPHPHashedPassword(
        string $username,
        #[\SensitiveParameter] string $password,
    ): int {
        // get password hash
        $user_id_and_hash_array = $this->getIDandPHPHashedPasswordForUsername($username);
        if (!empty($user_id_and_hash_array)) {
            $hashed_password = \Field::string($user_id_and_hash_array, 'password_hash');
            // check it
            if (password_verify($password, $hashed_password)) {
                // password is correct, so this user_id has logged in properly
                $user_id = \Field::int($user_id_and_hash_array, 'user_id');

                // The one moment the plain password is in hand: if the stored hash is
                // behind what PasswordHash makes today (bcrypt from before argon2id,
                // or an older cost), replace it.
                if (PasswordHash::needsRehash($hashed_password)) {
                    new \Database\PasswordRepository($this->di_pdo)->updatePasswordHash(
                        $user_id,
                        PasswordHash::make($password),
                    );
                }

                return $user_id;
            }
        } else {
            // Spend the same time as for a real user, so how long a failed
            // login takes does not reveal whether the username exists. So
            // check against a hash of the kind real users have, and throw
            // the answer away.
            password_verify($password, PasswordHash::absentUserHash());
            return 0;
        }

        return 0;
    }


    private function getUserIdForCookieInDatabase(
        #[\SensitiveParameter] string $cookie,
        string $user_agent
    ): int {
        $cookie_hash = hash('sha256', $cookie);
        $user_agent_md5 = md5($user_agent);
        $user_id = $this->di_cookies->findUserId($cookie_hash, $user_agent_md5);
        if ($user_id <= 0) {
            $refused = $this->di_cookies->whyRefused($cookie_hash, $user_agent_md5);
            $who = $refused['user_id'] > 0 ? (string) $refused['user_id'] : 'N/A';
            $current_ip = \Field::string($this->di_request->server, 'REMOTE_ADDR', 'unknown');
            $this->logAuth("user_id: {$who}, IP: {$current_ip} - Cookie refused: {$refused['reason']}");
        }
        return $user_id;
    }

    public function isLoggedIn(): bool
    {
        return $this->who_is_logged_in > 0;
    }

    public function loggedInID(): int
    {
        return $this->who_is_logged_in;
    }


    /**
     * Sign this user out of every OTHER browser: the remember-me cookie in
     * hand keeps working, everything else is revoked server-side. Call it
     * whenever the password changes. Returns how many sessions were revoked.
     */
    public function revokeOtherSessions(): int
    {
        if ($this->who_is_logged_in <= 0) {
            return 0;
        }
        return $this->di_cookies->revokeAllForUser($this->who_is_logged_in, $this->presentedCookieHash());
    }

    /**
     * Every browser this user is signed in on, this one flagged is_current.
     *
     * @return list<Device>
     */
    public function devices(): array
    {
        if ($this->who_is_logged_in <= 0) {
            return [];
        }
        return $this->di_cookies->listForUser($this->who_is_logged_in, $this->presentedCookieHash());
    }

    /**
     * Sign one of this user's devices out. A cookie_id that is not theirs
     * revokes nothing. Returns whether a device went away.
     */
    public function revokeDevice(int $cookie_id): bool
    {
        if ($this->who_is_logged_in <= 0) {
            return false;
        }
        return $this->di_cookies->revokeDevice($this->who_is_logged_in, $cookie_id);
    }

    /**
     * Name THIS device, the browser making the request (null takes the name
     * away). Other devices cannot be renamed from here: a stolen session gets
     * to touch itself and nothing else. Returns whether a live row was named.
     */
    public function renameThisDevice(?string $name): bool
    {
        $cookie_hash = $this->presentedCookieHash();
        if ($this->who_is_logged_in <= 0 || $cookie_hash === null) {
            return false;
        }
        return $this->di_cookies->rename($this->who_is_logged_in, $cookie_hash, $name);
    }

    /**
     * SHA-256 of the remember-me cookie this browser sent, or null without one.
     */
    private function presentedCookieHash(): ?string
    {
        $presented = \Field::string($this->di_request->cookie, $this->cookieName());
        return $presented !== '' ? hash('sha256', $presented) : null;
    }

    public function logout(): void
    {
        // Revoke this browser's row, not only its cookie: a copied cookie
        // value must stop working once its owner has logged out.
        $cookie_hash = $this->presentedCookieHash();
        if ($cookie_hash !== null) {
            $this->di_cookies->revoke($cookie_hash);
        }
        $this->who_is_logged_in = 0;
        $this->killCookie();
        session_destroy();
        \Startup\Session::start();
        session_regenerate_id();
    }

    private function killCookie(): void
    {
        $cookie_options = \Auth\CookieOptions::build(time() - 3600);
        setcookie($this->cookieName(), '', $cookie_options);
        $this->who_is_logged_in = 0;
    }

    /**
     * The remember-me cookie's name in the browser: Config's cookie_name
     * behind the __Host- prefix. Every read and write of the cookie uses it.
     */
    private function cookieName(): string
    {
        return CookieOptions::name($this->di_config->cookie_name);
    }
}
