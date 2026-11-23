<?php

declare(strict_types=1);

// Run only by the independently designated collector on a trusted environment.
// This script does not bootstrap Laravel, fetch uploads, remove files or print PII.
$reference = trim((string) getenv('HOA_TRUSTED_COLLECTION_REFERENCE'));
if (PHP_SAPI !== 'cli' || strlen($reference) < 10 || count($argv) !== 2) {
    fwrite(STDERR, "A non-secret trusted-collection evidence reference and private output filename are required. No collection performed.\n");
    exit(2);
}
$root = '/home/u130796816/domains/southvillehoams.com/public_html';
$evidence = '/home/u130796816/.hoa-private/incident-evidence';
$output = $argv[1];
if (realpath($root) !== $root || realpath(dirname($output)) !== $evidence || is_link($evidence)
    || ! is_dir($evidence) || (fileperms($evidence) & 0077) !== 0 || file_exists($output) || is_link($output)
    || ! preg_match('/\A[a-zA-Z0-9_-]+\.json\z/', basename($output))) {
    fwrite(STDERR, "Unsafe target or output directory; refusing collection.\n");
    exit(3);
}
$records = [];
$errors = [];
$candidates = [
    'public' => $root.'/public',
    'public_storage' => $root.'/storage/app/public',
    'private_storage' => $root.'/storage/app/private',
    'application_logs' => $root.'/storage/logs',
    'hosting_logs' => '/home/u130796816/domains/southvillehoams.com/logs',
];
foreach ($candidates as $scope => $directory) {
    if (! is_dir($directory) || is_link($directory)) {
        $errors[] = ['scope' => $scope, 'reason' => 'directory_missing_or_symlink_requires_review'];

        continue;
    }
    try {
        // No FOLLOW_SYMLINKS: aliases are recorded, never traversed implicitly.
        $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if (count($records) >= 20000) {
                $errors[] = ['scope' => $scope, 'reason' => 'inventory_limit_reached'];
                break;
            }
            $relative = substr($file->getPathname(), strlen($directory) + 1);
            $record = ['scope' => $scope, 'relative_path' => $relative, 'symlink' => $file->isLink(),
                'bytes' => $file->getSize(), 'modified_at_utc' => gmdate(DATE_ATOM, $file->getMTime()),
                'mode' => sprintf('%04o', $file->getPerms() & 0777)];
            if ($file->isLink()) {
                $record['link_target'] = readlink($file->getPathname());
            } elseif ($file->isFile()) {
                // Hash bytes only; no document content is copied to this report.
                $record['sha256'] = hash_file('sha256', $file->getPathname()) ?: null;
            }
            $records[] = $record;
        }
    } catch (Throwable) {
        $errors[] = ['scope' => $scope, 'reason' => 'incomplete_inventory_review_privately'];
    }
}
umask(0077);
$handle = fopen($output, 'x');
if (! is_resource($handle)) {
    exit(4);
}
$payload = json_encode(['collected_at_utc' => gmdate(DATE_ATOM), 'collector_evidence_reference' => $reference,
    'independent_clearance_implied' => false, 'scope_limitations' => ['metadata_and_hashes_only', 'symlinks_not_followed', 'no_access_log_content_preserved', 'no_http_exposure_verification', 'no_upload_content_copy'],
    'records' => $records, 'gaps' => $errors], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
if (fwrite($handle, $payload) !== strlen($payload)) {
    fclose($handle);
    exit(5);
}
fclose($handle);
echo json_encode(['private_inventory_written' => true, 'records' => count($records), 'gaps' => count($errors),
    'sha256' => hash_file('sha256', $output), 'sensitive_details_printed' => false], JSON_THROW_ON_ERROR).PHP_EOL;
