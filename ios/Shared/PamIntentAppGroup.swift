import Foundation

/// The App Group the app and its App Intents extension share: the app writes the
/// actions PHP registers, the extension reads them for Siri and Shortcuts. The
/// entitlements of both name `group.<application id>.pam-native`, and the
/// extension's bundle id is the application id plus `.intents`
/// (`bundleSuffix` in pam-native.plugin.json), so only the extension drops that
/// suffix, once, at the end: an application id such as `dev.intents.demo` keeps
/// its own `.intents`.
public enum PamIntentAppGroup {
    static let extensionSuffix = ".intents"

    public static var current: String {
        suiteName(bundleIdentifier: Bundle.main.bundleIdentifier ?? "", isExtension: Bundle.main.bundleURL.pathExtension == "appex")
    }

    static func suiteName(bundleIdentifier: String, isExtension: Bool) -> String {
        var applicationId = bundleIdentifier
        if isExtension, applicationId.hasSuffix(extensionSuffix) {
            applicationId.removeLast(extensionSuffix.count)
        }
        return "group.\(applicationId).pam-native"
    }
}
