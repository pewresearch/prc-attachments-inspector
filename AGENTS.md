# PRC Attachments Inspector (`@prc/attachments-inspector`)

This plugin shows the media attached to a post in a block editor sidebar and in a report. It also helps editors find and repair image blocks whose attachment does not match the image URL.

## Code map

- Bootstrap: `prc-attachments-inspector.php`, then `includes/class-plugin.php`
- Modules, each with PHP and a JavaScript source folder: `includes/attachments-panel/` (editor sidebar), `includes/attachment-report/` (report), `includes/image-mismatch/` (scan and repair)
- REST: `includes/attachments-panel/class-attachments-panel.php`, `includes/attachment-report/class-attachment-report.php`, `includes/image-mismatch/class-image-mismatch.php`
- Ability: `includes/image-mismatch/class-ability.php`. WP-CLI: `includes/image-mismatch/class-cli.php` (`wp prc attachments-inspector mismatch-report`).
- Depends on: `prc-shared` (`@prc/hooks`). The report also loads on `prc-wp-admin-dataview` lists.
- Used by: `prc-art-direction`, `prc-chart-builder`, `prc-feature-flags` and `client-mu-plugins/wp-admin.php`

## Rules: do not break

- Other plugins use these names. `prc-art-direction` adds its panel through the `prc-platform.attachments-panel` JavaScript filter. `prc-chart-builder` adds charts through `prc_attachments_report_items`, and removes the `prc-platform-attachments-panel` and `prc-platform-image-mismatch` handles on its editor screens.
- The report on a published post is public. `Attachment_Report::can_read_attachments()` checks read access to the post in the `prc-api/v3/attachments-report/get/{post_id}` and `prc-api/v3/attachments-panel/get/{post_id}` routes. Get child posts through `get_readable_children()`, and keep the check on each chart in `prc-chart-builder`. The `attachmentsReport` query var replaces the post content with the report for any visitor. Do not add private fields to the response.
- The report, the panel, and the mismatch search leave out a protected file for users without `upload_files`. Use `PRC\Platform\User_Accounts\Protected_Files::hides_url()` before you add an attachment to a response.
- The mismatch rules exist twice: in PHP in `includes/image-mismatch/class-image-mismatch-scanner.php` and in JavaScript in `includes/image-mismatch/src/detect-mismatch.js`. Change both. A `/sites/N/` path is legacy unless N is 20. A block with no attachment ID is not a mismatch.
- Image import downloads a URL that the user sends. `includes/image-mismatch/class-image-mismatch.php` checks the host against an allowlist again on each redirect, through `pre_http_request`. Keep that filter around `download_url()`. Import also needs the `upload_files` capability.
- `enqueue_dataviews_assets()` in `includes/attachment-report/class-attachment-report.php` runs at priority 25. It does nothing unless the `prc-wp-admin-dataview` script is already enqueued, so an earlier priority can remove the report from admin lists.
- The scan summary is cached for one hour with the post modified date in the key. A change to an attachment alone does not refresh it before the hour ends.

## Test

- PHP: `npm run test:php -- prc-attachments-inspector`. `test-image-mismatch-missing-id.php` is a standalone script: `php tests/prc-attachments-inspector/phpunit/test-image-mismatch-missing-id.php`
- JS unit: `npm run test -w @prc/attachments-inspector`
- E2E (dev-env must run): `npx playwright test tests/prc-attachments-inspector/e2e`
- Build: `npx turbo build --filter=@prc/attachments-inspector`
- Add a changeset (`npx changeset`) when you change source files.

## Docs

- Developer docs: `docs/plugins/prc-attachments-inspector/`
- User guide: https://docs.pewresearch.org/plugins/prc-attachments-inspector/user-guide/ (`docs/plugins/prc-attachments-inspector/user-guide.md`)
