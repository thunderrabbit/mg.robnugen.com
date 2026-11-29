<div class="form-container">
    <h2 style="margin-top: 0;">Log In</h2>
    <?php if (isset($show_success_message) && $show_success_message): ?>
        <div style="background-color: var(--alert-success-bg); border: 1px solid var(--alert-success-border); color: var(--alert-success-text); padding: 12px; border-radius: 4px; margin-bottom: 20px;">
            ✓ Account created successfully! Please log in with your new credentials.
        </div>
    <?php endif; ?>
    <?php if (!empty($login_error)): ?>
        <div style="background-color: var(--alert-error-bg); border: 1px solid var(--alert-error-border); color: var(--alert-error-text); padding: 12px; border-radius: 4px; margin-bottom: 20px;">
            <?= htmlspecialchars($login_error) ?>
        </div>
    <?php endif; ?>
    <form action="" method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($_SESSION['csrf_token']) ?>">
        <div class="form-row">
            <label for="username">Username:</label>
            <input type="text" name="username" id="username" required>
        </div>

        <div class="form-row">
            <label for="password">Password:</label>
            <div style="display: flex; align-items: center;">
                <input type="password" name="pass" id="password" data-send-as-hex required style="flex-grow: 1;">
                <button type="button" id="togglePassword" style="margin-left: 8px; cursor: pointer; padding: 2px 6px;">Show</button>
            </div>
        </div>

    <script src="/js/<?= SEMVER ?>/send-as-hex.js"></script>
    <script>
        const togglePassword = document.querySelector('#togglePassword');
        const password = document.querySelector('#password');

        togglePassword.addEventListener('click', function (e) {
            // toggle the type attribute
            const type = password.getAttribute('type') === 'password' ? 'text' : 'password';
            password.setAttribute('type', type);
            // toggle the eye slash icon
            this.textContent = type === 'password' ? 'Show' : 'Hide';
        });
    </script>

        <div class="form-row">
            <input type="submit" value="Log In">
        </div>
    </form>

    <p style="margin-top: 20px; color: var(--neutral);">
        Don't have an account? <a href="/login/register.php" style="color: var(--info);">Create one</a>
    </p>
</div>
