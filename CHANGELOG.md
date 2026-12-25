# Changelog

## 1.0.0 — 2026-12-25

First release.

- `RbacManager` component: sections, levels and the action map from config; superadmin; checks `can()`, `canRoute()`,
  `isStaff()`, `isSuperadmin()`.
- `AuthManager` (DbManager with superadmin bypass and per-request assignment cache).
- `SectionAccess` filter with logging to yura1976/yii2-audit.
- Staff and role screens, own password, own 2FA page; console `staff/superadmin`, `staff/reset-2fa`, `staff/list`.
- Password reset by e-mail code (`ResetCodeProviderInterface`, `DbResetCodeProvider`), notifications (`NotifierInterface`, `MailNotifier`).
- `SessionGuard`: log out other sessions after a password change.
- TOTP 2FA: setup with QR code, backup codes, trusted devices, lock, reset.
- Migrations: base permissions and roles, 2FA tables, reset codes.
- English and Russian messages.
