<?php

/**
 * Authentication and settings page texts (AI phase 7.1).
 *
 * Keys like `auth.login_title` are shared with the frontend by
 * `HandleInertiaRequests` (`translations`); pages use `$t('auth.*')`.
 */
return [
    // Stock Laravel keys: this file fully replaces `lang/{locale}/auth.php`,
    // so the framework messages must stay here.
    'failed' => 'These credentials do not match our records.',
    'password' => 'The provided password is incorrect.',
    'throttle' => 'Too many login attempts. Please try again in :seconds seconds.',

    // Page headings (exported from the page `layout` module).
    'login_title' => 'Log in to your account',
    'login_description' => 'Enter your e-mail and password to log in',
    'register_title' => 'Create an account',
    'register_description' => 'Fill in the fields below to create your account',
    'forgot_title' => 'Forgot password',
    'forgot_description' => 'Enter your e-mail to receive a password reset link',
    'reset_title' => 'Reset password',
    'reset_description' => 'Enter a new password for your account',
    'verify_title' => 'Email verification',
    'verify_description' => 'Verify your address using the link in the email',
    'confirm_title' => 'Confirm password',
    'confirm_description' => 'Secure area: confirm your password to continue',

    // Fields and labels.
    'email' => 'E-mail',
    'email_placeholder' => 'email@example.com',
    'password' => 'Password',
    'password_confirm' => 'Confirm password',
    'name' => 'Name',
    'name_placeholder' => 'Full name',
    'remember' => 'Remember me',

    // Actions.
    'login_button' => 'Log in',
    'register_button' => 'Create account',
    'forgot_button' => 'Email password reset link',
    'forgot_link' => 'Forgot your password?',
    'reset_button' => 'Reset password',
    'resend_button' => 'Resend verification email',
    'confirm_button' => 'Confirm password',
    'log_in' => 'Log in',
    'sign_up' => 'Sign up',
    'log_out' => 'Log out',
    'no_account' => "Don't have an account?",
    'have_account' => 'Already have an account?',
    'or_return' => 'Or, return to',
    'verify_sent' => 'A new verification link has been sent to the address you provided during registration',

    // Settings section headings.
    'settings_title' => 'Settings',
    'settings_description' => 'Manage your profile and account settings',
    'settings_profile_breadcrumb' => 'Profile settings',
    'settings_profile_title' => 'Profile',
    'settings_profile_description' => 'Update your name and email address',
    'settings_email_unverified' => 'Your email address is unverified.',
    'settings_resend' => 'Click here to re-send the verification email.',
    'settings_verify_sent' => 'A new verification link has been sent to your email address.',
    'settings_security_breadcrumb' => 'Security settings',
    'settings_password_title' => 'Update password',
    'settings_password_description' => 'Ensure your account is using a long, random password to stay secure',
    'current_password' => 'Current password',
    'new_password' => 'New password',
    'settings_appearance_breadcrumb' => 'Appearance settings',
    'appearance_description' => 'Update the appearance settings for your account',
    'delete_account_title' => 'Delete account',
    'delete_account_description' => 'Delete your account and all of its resources',
    'warning' => 'Warning',
    'delete_account_warning' => 'Please proceed with caution, this cannot be undone.',
    'delete_account_confirm' => 'Are you sure you want to delete your account?',
    'delete_account_confirm_description' => 'Once your account is deleted, all of its resources and data will also be permanently deleted. Please enter your password to confirm.',
    'delete_account_button' => 'Delete account',
    'security' => 'Security',
    'appearance' => 'Appearance',

    // Two-factor challenge.
    'two_factor_title' => 'Two-factor authentication',
    'two_factor_description' => 'Enter the code from your authenticator app',
    'two_factor_auth_title' => 'Authentication code',
    'two_factor_auth_description' => 'Enter the authentication code provided by your authenticator application.',
    'two_factor_recovery_title' => 'Recovery code',
    'two_factor_recovery_description' => 'Please confirm access to your account by entering one of your emergency recovery codes.',
    'two_factor_use_auth' => 'login using an authentication code',
    'two_factor_use_recovery' => 'login using a recovery code',
    'two_factor_code' => 'Code',
    'recovery_code' => 'Recovery code',
    'recovery_code_placeholder' => 'Enter recovery code',
    'or_you_can' => 'or you can',
    'continue' => 'Continue',
];
