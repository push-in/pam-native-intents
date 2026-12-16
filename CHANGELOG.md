# Changelog

## Unreleased

- README: the Install steps say the plugin needs iOS 18.0 and how the app's
  `ios.minimumVersion` gets there (`pam doctor --fix` on PAM Native 1.59.2 and
  newer, or by hand on 1.59.1 and older) (push-in/pam-team#785).

## 0.2.2 - 2026-12-15

- iOS: privacy manifests for the app target and the `PamAppIntents` extension (App Group defaults): `UserDefaults` `1C8F.1` in `ios/Resources` and `ios/IntentExtensionResources` (push-in/pam-team#740). Reading or writing an App Group
  suite is a required reason API that the app's own manifest does not cover (its `CA92.1` is for the
  app's own defaults), and an app extension needs its own `PrivacyInfo.xcprivacy`; without them App
  Store Connect rejects the upload (ITMS-91053). `tests/privacy-manifests.php` checks every bundle the
  plugin adds against the required reason APIs its Swift calls.

## 0.1.2 - 2026-08-24

- Expand the plugin contract through the complete pre-1.0 PAM Native line.

## 0.1.1 - 2026-08-24

- Certify PAM Native 0.9.1 while preserving the supported 0.8 line.

## 0.1.0 - 2026-08-01

- Initial public release of the documented PAM Native package contract.
- Add bounded input validation, sequential integer protocol enums, automated
  package tests, and PHP 8.4/8.5 continuous integration.
