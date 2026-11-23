<?php

declare(strict_types=1);
use App\Models\AuditLog;
use App\Models\Complaint;
use App\Models\ContactMessage;
use App\Models\ContactMessageActivity;
use App\Models\Project;
use Illuminate\Contracts\Console\Kernel;

// Read-only assertions for the disposable browser DB, never an HTTP endpoint.
$database = realpath((string) getenv('DB_DATABASE'));
$temporary = realpath(sys_get_temp_dir());
if (PHP_SAPI !== 'cli' || getenv('HOA_FUNCTIONAL_AUDIT') !== 'true' || getenv('APP_ENV') !== 'testing'
    || getenv('DB_CONNECTION') !== 'sqlite' || ! $database || ! $temporary
    || ! str_starts_with(dirname($database), $temporary.DIRECTORY_SEPARATOR.'hoa-alert-browser-interface-')) {
    throw new RuntimeException('Only isolated functional browser fixtures may be inspected.');
}
require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
if (! $app->environment('testing') || config('database.default') !== 'sqlite'
    || realpath(config('database.connections.sqlite.database')) !== $database || config('mail.default') !== 'array'
    || config('textbee.enabled') !== false) {
    throw new RuntimeException('Unsafe effective functional fixture configuration.');
}
echo json_encode([
    'inquiries' => ContactMessage::withTrashed()->get(['id', 'user_id', 'subject', 'status', 'handled_by', 'deleted_at'])->toArray(),
    'complaints' => Complaint::withTrashed()->with('caseAttachments:id,complaint_id,disk,path')->get(['id', 'homeowner_id', 'subject', 'status', 'deleted_at'])->toArray(),
    'activities' => ContactMessageActivity::get(['contact_message_id', 'type', 'body'])->toArray(),
    'projects' => Project::withTrashed()->withCount('images')->get(['id', 'title', 'description', 'completion_status', 'published_at', 'deleted_at'])->toArray(),
    'audit' => AuditLog::latest('id')->limit(100)->get(['auditable_type', 'auditable_id', 'action'])->toArray(),
], JSON_THROW_ON_ERROR);
