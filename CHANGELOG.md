# @prc/attachments-inspector

## 1.2.4

### Patch Changes

- 35bc15c: The attachments report and the editor attachments panel now show attachments and charts only from posts the current user can read. Reports on published posts stay public, and logged-out visitors now also see the published charts in them.
- 11a54a0: The Fix Mismatch image search now lists only media that the current user can view.
- b06174b: Three actions now check that the user can edit the specific post, not only that they can edit posts in general: detaching media from a post, transforming a post with the Content Transformer ability, and pushing a social package to Hootsuite. Editors, producers, and designers can still do all three on any post. Contributors and authors can do them on posts they can edit.
- 8f73e7a: DRM protected files are left out of the attachment report, panel, and mismatch search for readers who cannot upload files, and out of sitemap image entries for everyone.

## 1.2.3

### Patch Changes

- c4ed0fa: Admin lists, data forms, and settings screens now run on DataViews 22.1, the version that ships with Gutenberg 24.5. Row and bulk actions in admin lists show text labels such as "Edit" and "Move to trash" instead of icons.

## 1.2.1

### Patch Changes

- 1d96db5: These plugins now require the renamed PRC Shared plugin, `prc-shared`, instead of `prc-scripts`.
