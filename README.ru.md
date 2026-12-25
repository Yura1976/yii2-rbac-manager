# yii2-rbac-manager

Права по разделам для админок на Yii2 **advanced** поверх стандартного `yii\rbac\DbManager`.

* роль сотрудника — набор прав **«раздел × уровень»** (чтение, правка, удаление, выгрузка); разделы, уровни и карта
  «контроллер/действие → раздел и уровень» — в конфиге;
* действие без разметки запрещено всем, кроме **суперадмина**: новое действие не окажется открытым;
* суперадмин проходит любую проверку, в матрице не настраивается и один управляет сотрудниками и ролями;
* фильтр доступа админки (`beforeAction`) с записью в журнал [yura1976/yii2-audit](https://github.com/Yura1976/yii2-audit):
  правки, выгрузки, просмотры разделов с персональными данными, отказы;
* экраны: **Сотрудники** (учётки, роли, 2FA, «Отключить доступ»), **Роли и права** (матрица), **Мой пароль**,
  **Двухфакторный вход**;
* **сброс пароля по коду из письма** для сотрудников (своя таблица + стандартный mailer или свой провайдер и шаблоны);
* **выход со всех устройств** после смены пароля (SessionGuard);
* **2FA (TOTP)** для выбранных ролей: QR рисуется в браузере, резервные коды, «доверять устройству 30 дней», блокировка
  после 5 неверных кодов, сброс суперадмином или консолью;
* консоль: `staff/superadmin`, `staff/reset-2fa`, `staff/list`;
* сообщения на английском и русском; представления — нейтральная разметка Bootstrap, заменяются своими.

PHP 8.1+, Yii 2.0.45+.

## Установка

```bash
composer require yura1976/yii2-rbac-manager

php yii migrate --migrationPath=@yii/rbac/migrations
php yii migrate --migrationNamespaces='yura1976\audit\migrations'
php yii migrate --migrationNamespaces='yura1976\rbac\migrations'
php yii staff/superadmin admin@example.com
```

## Настройка

Полный пример — в английском [README](README.md#configuration). Коротко:

* `common/config/main.php`: `authManager` → `yura1976\rbac\components\AuthManager`, компонент `rbac`
  (`yura1976\rbac\RbacManager`) с `sections`, `routes`, `publicRoutes`, `userClass`, `twoFactor`;
* `backend/config/main.php`: `'bootstrap' => ['log', 'audit', 'rbac']`, `'as access' => SectionAccess::class`,
  `user` → `'on afterLogin' => [SessionGuard::class, 'onLogin']`, `controllerMap` для `audit`;
* `console/config/main.php`: `'bootstrap' => ['log', 'audit', 'rbac']`;
* в `SiteController::actions()` админки — действия `two-factor`, `two-factor-setup`, `request-password-reset`,
  `reset-password-code`, `resend-reset-code` (у каждого свойства `view` и `layout`);
* в форме входа после верного пароля — `TwoFactor::startLogin($user, $remember)`.

Свои письма и коды: `resetCodes` (`ResetCodeProviderInterface`), `notifier` (`NotifierInterface`), `passwordSetter`.
Свои представления: `viewPath` компонента `rbac` или тема.

Роли с обязательной 2FA и ключ шифрования можно задать параметрами приложения `twoFactorRoles` и `twoFactorKey`
(без ключа — `cookieValidationKey` запроса; если его сменить, сохранённые секреты не расшифруются — сбросьте 2FA).

Проверки в коде: `Yii::$app->rbac->can('orders', 'export')`, `canRoute(['order/update', 'id' => 5])`, `isStaff()`,
`isSuperadmin()`.

## Тесты

```bash
composer install
vendor/bin/phpunit
```

## Лицензия

MIT, см. [LICENSE](LICENSE). Встроенный [qrcode-generator](https://github.com/kazuhikoarase/qrcode-generator) — MIT, © Kazuhiko Arase.
