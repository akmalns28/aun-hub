# Testing AUN Hub

```sh
php artisan test
php artisan test --compact tests/Feature/FoundationTest.php
php artisan test --compact tests/Feature/UiPreviewTest.php
vendor/bin/pint --test
npm run build
composer audit
npm audit
```

PHPUnit 12 uses `phpunit.xml`. Feature tests require `pdo_sqlite` and migrate SQLite in memory when needed. The test bootstrap keeps the application `.env` and normal configuration, route, and event caches out of the feature tests. It rejects cached configuration and any effective database other than SQLite in memory, and removes other configured SQL connections before providers boot. PHPUnit supplies array cache, array session, sync queue, and array mail. Laravel HTTP client traffic requires an explicit fake for the expected endpoint. Feature tests generate an ephemeral encryption key, and GitHub Actions supplies an ephemeral key for its test job.

The suite covers boot, configuration defaults, home and health routes, foundation migrations, production debug and cookie defaults, CSRF rejection, local preview registration, compiled route guards, layouts, component markup and escaping, and custom error responses. PHP assertions cover what the server renders. Browser interactions require a browser with the built assets. See the [PHPUnit 12.5 XML configuration reference](https://docs.phpunit.de/en/12.5/xml-configuration-file.html) for environment variable overrides.

## Browser smoke checks

Run the app locally with `npm run build`, then open `/ui-preview` and the three layout previews in Chrome or Edge. Keep `APP_ENV=local` and use fictional fixtures.

1. Trigger a toast and an alert. Cancel a destructive confirmation, then repeat it and confirm. Verify both outcomes.
2. Submit the empty preview form and verify error feedback and focus. Complete the name, email, HTTP or HTTPS URL, native select, and searchable single and multiple selects. Submit again and use Reset to restore the initial selections.
3. Search, sort, and page the table. Export CSV, Excel, and PDF. In the Network panel, verify Excel and PDF libraries appear when the relevant export is requested.
4. Switch light, dark, and system themes. Reload and navigate across preview layouts. On the administration preview, open and close the Bootstrap modal and check there is one backdrop.
5. Check the console for page errors and the Network panel for missing assets or external page requests.

## Future MySQL 8 integration checks

The foundation suite always uses SQLite. For future coverage of MySQL-specific SQL, index behavior, or collations, provision a fresh, disposable MySQL 8 container or dedicated CI service. Create a test database and a user whose privileges are limited to that database. Provide the connection to a separate integration suite and verify its host and database before any migration or cleanup.

When those tests are added, give them their own test bootstrap and PHPUnit configuration, such as `phpunit.mysql.xml`. Use a dedicated test base case with a fail-closed database check, then run `vendor/bin/phpunit --configuration phpunit.mysql.xml` for that service. Keep the default `php artisan test` suite on SQLite. Run destructive migration commands only on a verified disposable test database.
