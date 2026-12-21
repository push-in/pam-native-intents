<?php

declare(strict_types=1);

// The app writes the registered actions to the App Group and the App Intents
// extension reads them, so both must compute the same group from their bundle
// ids: the application id, and the application id plus ".intents" for the
// extension. Removing every ".intents" also cut it out of an application id
// such as dev.intents.demo, and Siri and Shortcuts never showed the actions
// (push-in/pam-team#971).
//
// Returns the number of failures; prints one line per check.

$root = dirname(__DIR__);
$failures = 0;
$check = static function (bool $ok, string $label) use (&$failures): void {
    echo ($ok ? 'PASS ' : 'FAIL ').$label."\n";
    $failures += $ok ? 0 : 1;
};

$swift = [];
foreach (['ios/Shared', 'ios/Sources', 'ios/IntentExtension'] as $dir) {
    foreach (glob($root.'/'.$dir.'/*.swift') ?: [] as $file) {
        $swift[substr($file, strlen($root) + 1)] = (string) file_get_contents($file);
    }
}
$suites = 0;
foreach ($swift as $file => $source) {
    $check(!preg_match('/replacingOccurrences\s*\(\s*of\s*:\s*"\.intents"/', $source), "{$file} does not remove \".intents\" from the middle of a bundle id");
    if ($file === 'ios/Shared/PamIntentAppGroup.swift') {
        continue;
    }
    preg_match_all('/UserDefaults\s*\(\s*suiteName\s*:\s*([^)]*)\)/', $source, $matches);
    foreach ($matches[1] as $argument) {
        $suites++;
        $check(trim($argument) === 'PamIntentAppGroup.current', "{$file} opens the App Group through PamIntentAppGroup.current".(trim($argument) === 'PamIntentAppGroup.current' ? '' : " (found {$argument})"));
    }
}
$check($suites === 2, "the app (IntentsModule) and the extension (PamIntentActionQuery) open the App Group: {$suites} of 2");

// Run the Swift itself where a Swift toolchain is installed (the CI's Ubuntu
// image ships one): the same group for the app and its extension.
$swiftc = trim((string) shell_exec('command -v swiftc 2>/dev/null'));
if ($swiftc === '') {
    echo "SKIP Swift App Group cases: no swiftc on PATH\n";
    return $failures;
}
$work = sys_get_temp_dir().'/pam-intents-app-group-'.getmypid();
@mkdir($work, 0700, true);
file_put_contents($work.'/main.swift', <<<'SWIFT'
    for (app, expected) in [
        ("a.b", "group.a.b.pam-native"),
        ("dev.intents.demo", "group.dev.intents.demo.pam-native"),
        ("x.intents", "group.x.intents.pam-native"),
        ("com.example.intentsapp", "group.com.example.intentsapp.pam-native"),
    ] {
        let fromApp = PamIntentAppGroup.suiteName(bundleIdentifier: app, isExtension: false)
        let fromExtension = PamIntentAppGroup.suiteName(bundleIdentifier: app + ".intents", isExtension: true)
        print("\(app) app=\(fromApp) extension=\(fromExtension) \(fromApp == expected && fromExtension == expected ? "ok" : "WRONG, expected \(expected)")")
    }
    SWIFT);
$command = escapeshellarg($swiftc).' -module-name PamIntentsAppGroupTest -o '.escapeshellarg($work.'/check').' '
    .escapeshellarg($root.'/ios/Shared/PamIntentAppGroup.swift').' '.escapeshellarg($work.'/main.swift').' 2>&1';
exec($command, $output, $status);
$check($status === 0, 'PamIntentAppGroup.swift compiles with swiftc'.($status === 0 ? '' : ': '.implode(' ', $output)));
if ($status === 0) {
    $lines = [];
    exec(escapeshellarg($work.'/check').' 2>&1', $lines, $status);
    $check($status === 0 && count($lines) === 4, 'the Swift cases run');
    foreach ($lines as $line) {
        $check(str_ends_with($line, ' ok'), 'Swift: '.$line);
    }
}
array_map('unlink', glob($work.'/*') ?: []);
@rmdir($work);

return $failures;
