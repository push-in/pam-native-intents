<?php

declare(strict_types=1);

// Every bundle this plugin adds to an app (its code in the app target and each
// app extension) needs a PrivacyInfo.xcprivacy that declares the required
// reason APIs its Swift calls; App Store Connect rejects the upload otherwise
// (ITMS-91053). The app's own manifest (PAM Native's ios-host) does not cover
// an extension, and its UserDefaults reason (CA92.1) does not cover an App
// Group suite (1C8F.1). push-in/pam-team#740.
//
// Returns the number of failures; prints one line per check.

$root = dirname(__DIR__);

/** Required reason API categories, how Swift reaches them, and the reasons that fit a PAM plugin. */
$categories = [
    'NSPrivacyAccessedAPICategoryUserDefaults' => [
        'UserDefaults(suiteName:' => '/\bUserDefaults\s*\(\s*suiteName\s*:/',
        'UserDefaults.standard' => '/\bUserDefaults\s*\.\s*standard\b/',
    ],
    'NSPrivacyAccessedAPICategoryFileTimestamp' => [
        'file dates' => '/\b(creationDate|contentModificationDate|modificationDate|NSFileCreationDate|NSFileModificationDate|attributesOfItem)\b/',
        'stat()' => '/\b(stat|fstat|lstat|fstatat|getattrlist)\s*\(/',
    ],
    'NSPrivacyAccessedAPICategorySystemBootTime' => [
        'uptime' => '/\b(systemUptime|mach_absolute_time)\b/',
    ],
    'NSPrivacyAccessedAPICategoryDiskSpace' => [
        'volume capacity' => '/\b(volumeAvailableCapacity\w*|volumeTotalCapacity|systemFreeSize|systemSize|NSFileSystemFreeSize|NSFileSystemSize|statfs|statvfs)\b/',
    ],
    'NSPrivacyAccessedAPICategoryActiveKeyboards' => [
        'input modes' => '/\bactiveInputModes\b/',
    ],
];
/** The reasons each use calls for: App Group suites are 1C8F.1, the app's own defaults CA92.1. */
$reasons = [
    'UserDefaults(suiteName:' => ['1C8F.1'],
    'UserDefaults.standard' => ['CA92.1', '1C8F.1'],
    'file dates' => ['C617.1', '3B52.1', '0A2A.1'],
    'stat()' => ['C617.1', '3B52.1', '0A2A.1'],
    'uptime' => ['35F9.1', '8FFB.1', '3D61.1'],
    'volume capacity' => ['E174.1', '85F4.1', '7D9E.1', 'B728.1'],
    'input modes' => ['3EC4.1', '54BD.1'],
];

$failures = 0;
$count = 0;
$check = static function (string $name, bool $passed) use (&$failures, &$count): void {
    ++$count;
    if (!$passed) {
        ++$failures;
    }
    echo ($passed ? 'PASS ' : 'FAIL ').$name."\n";
};

/** @return array{tracking: bool|null, apis: array<string, list<string>>}|null */
$readManifest = static function (string $path): ?array {
    $document = new DOMDocument();
    if (!is_file($path) || @$document->load($path, LIBXML_NONET) !== true) {
        return null;
    }
    $xpath = new DOMXPath($document);
    $tracking = $xpath->query('/plist/dict/key[.="NSPrivacyTracking"]/following-sibling::*[1]')->item(0);
    $apis = [];
    foreach ($xpath->query('/plist/dict/key[.="NSPrivacyAccessedAPITypes"]/following-sibling::array[1]/dict') ?: [] as $entry) {
        $type = $xpath->query('key[.="NSPrivacyAccessedAPIType"]/following-sibling::string[1]', $entry)->item(0)?->textContent;
        $list = [];
        foreach ($xpath->query('key[.="NSPrivacyAccessedAPITypeReasons"]/following-sibling::array[1]/string', $entry) ?: [] as $reason) {
            $list[] = $reason->textContent;
        }
        if ($type !== null) {
            $apis[$type] = $list;
        }
    }

    return ['tracking' => $tracking === null ? null : $tracking->nodeName === 'true', 'apis' => $apis];
};

$descriptor = json_decode((string) file_get_contents($root.'/pam-native.plugin.json'), true, flags: JSON_THROW_ON_ERROR);
$ios = $descriptor['ios'] ?? [];
$bundles = [['app target', $ios['sourceDirs'] ?? [], $ios['resourceDirs'] ?? []]];
foreach ($ios['extensions'] ?? [] as $extension) {
    $bundles[] = ['extension '.$extension['name'], $extension['sourceDirs'] ?? [], $extension['resourceDirs'] ?? []];
}

foreach ($bundles as [$bundle, $sourceDirs, $resourceDirs]) {
    $uses = [];
    foreach ($sourceDirs as $directory) {
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file->getExtension() !== 'swift') {
                continue;
            }
            // Comments never reach the binary.
            $code = (string) preg_replace(['~/\*.*?\*/~s', '~//[^\n]*~'], '', (string) file_get_contents($file->getPathname()));
            foreach ($categories as $category => $patterns) {
                foreach ($patterns as $use => $pattern) {
                    if (preg_match($pattern, $code) === 1) {
                        $uses[$category][$use][] = $directory.'/'.substr($file->getPathname(), strlen($root.'/'.$directory) + 1);
                    }
                }
            }
        }
    }
    if ($uses === []) {
        $check("{$bundle}: calls no required reason API", true);
        continue;
    }
    $manifests = array_values(array_filter(
        array_map(static fn (string $directory): string => $root.'/'.$directory.'/PrivacyInfo.xcprivacy', $resourceDirs),
        'is_file',
    ));
    $check("{$bundle}: ships exactly one PrivacyInfo.xcprivacy in its resourceDirs", count($manifests) === 1);
    $manifest = $manifests === [] ? null : $readManifest($manifests[0]);
    $check("{$bundle}: the privacy manifest is a property list that declares no tracking", $manifest !== null && $manifest['tracking'] === false);
    foreach ($uses as $category => $byUse) {
        foreach ($byUse as $use => $files) {
            $declared = $manifest['apis'][$category] ?? [];
            $check(
                "{$bundle}: {$use} (".implode(', ', array_unique($files)).") is declared as {$category} with ".implode(' or ', $reasons[$use]),
                array_intersect($declared, $reasons[$use]) !== [],
            );
        }
    }
    foreach (array_keys($manifest['apis'] ?? []) as $category) {
        $check("{$bundle}: {$category} is declared because the code uses it", isset($uses[$category]));
    }
}

echo "privacy manifests: {$count} checks, {$failures} failures\n";

return $failures;
