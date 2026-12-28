# Changelog

## 1.1.1 — 2026-12-28

- Documentation only: author section in README.md / README.ru.md, `authors` and `homepage` in composer.json.
  No code changes.

## 1.1.0 — 2026-12-25

Sections and route bindings edited by the superadmin on top of the config. Nothing changes until something is edited:
empty tables (or no tables) — the map is exactly the config.

- Migration `M261225100000RbacSectionOverrides`: tables `rbac_section` (changes of config sections and new sections)
  and `rbac_route` (route → section and level; `controller/*` — whole controller; `!` — superadmin only).
- `RbacManager::sections()` — config + database (title, levels, personal data flag, order, source); `configSections()`,
  `hasSection()`, `explain()` (source of a mapping: config, crud, db, db-controller, db-crud), `isLockedRoute()`,
  `syncPermissions()`, `rolesWithPermissions()`, `scannedRoutes()`, `unassignedRoutes()`, `knownRoutes()`, `invalidate()`.
  Options `dbOverrides`, `sectionTable`, `routeTable`, `cache`, `cacheKey`, `cacheDuration`, `lockedRoutes`,
  `scanModules`, `scanCacheDuration`, `unassignedReminder`, `sectionsRoute`.
- Page «Sections and access» (`SectionController`, id `sections`, superadmin only): sections, bindings, filters
  (not mapped, changed, protected), «Return as in the config» for a section, a route and everything.
- `RouteScanner`: controllers of the application, `controllerMap` and modules; inline actions and `actions()`.
- `UnassignedReminder` widget: reminder for the superadmin about not mapped actions.
- Permissions `sec:<section>:<level>` follow the sections: created, descriptions renamed, deleted with a section or a level
  (also from roles). Roles matrix shows the sections from the database.
- A controller mapped to `!` (superadmin only) covers all its actions, also those not listed (before: not mapped —
  also superadmin only, but now they are not reported as not mapped).
- `SectionAccess` resolves module controllers by their unique id (the config key may still be the controller id);
  `canRoute()` likewise.
- `ViewPathTrait`: a missing `<viewPath>/<controller>` directory falls back to the package views.
- AR models `RbacSection`, `RbacRoute` with labels for the action log.
- Page «Security» (`sections/security`): roles that must use 2FA stored in `rbac_setting` on top of the config; changes
  only with the current code of the superadmin (TOTP or backup), logged with role titles, mailed to all superadmins
  (`reset\SecurityNotifierInterface`, implemented by `MailNotifier`). Migration `M261225110000RbacSecurity`
  (`rbac_setting`, `staff_two_factor.voluntary`).
- `SectionAccess`: a logged in staff member whose roles now require 2FA is sent to the own 2FA page at once
  (`enforceTwoFactor`, `twoFactorRoute`).
- Voluntary 2FA: set up on the own page when not required (asked at login, trusted devices as usual), «ask at every
  login», disable by the current code. 2FA set up because of a role requirement is not asked when the requirement is
  removed; the key stays. `TwoFactor::roles()`, `configRoles()`, `asked()`, `isVoluntary()`, `setVoluntary()`, `disable()`.
- Console `staff/password <e-mail|id>`: emergency password change — hidden input twice, TTY required, new auth key,
  trusted devices forgotten, 2FA kept, log and e-mail to the superadmins.
- Russian messages for the new page; missing translations of 1.0 added («Role «{title}»», «Account: {email}»,
  ««Roles and permissions»»).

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
