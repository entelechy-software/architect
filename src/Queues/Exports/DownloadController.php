<?php

declare(strict_types=1);

namespace Entelechy\Architect\Queues\Exports;

use Entelechy\Architect\Support\ArchitectUser;
use Entelechy\Architect\Table\Permissions\PermissionGate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a queued export's file. The person must be signed in and be the one who asked, the file must still be kept, and
 * they must still be allowed to read and export the table: a link in an old email is not a standing permission.
 */
final class DownloadController
{
    public function __invoke(int $export, ExportQueue $queue): StreamedResponse
    {
        $record = QueuedExport::query()->find($export);
        $user = ArchitectUser::current();

        // The same answer for "no such export" and "not yours", so ids cannot be probed.
        abort_if($record === null || ! $queue->ownedBy($record, $user), 404);

        $disk = $record->disk;
        $path = $record->path;

        if (! $record->isDownloadable() || $disk === null || $path === null || ! Storage::disk($disk)->exists($path)) {
            abort(410, 'This export is no longer available. Ask for it again.');
        }

        $definition = $queue->definitionFor($record);
        $gate = app(PermissionGate::class);
        $gate->assertCanRead($user, $definition);
        $gate->assertGoverned($user, $definition, 'export');

        $record->forceFill(['downloaded_at' => now(), 'download_count' => $record->download_count + 1])->save();

        return Storage::disk($disk)->download($path, $record->filename ?? basename($path));
    }
}
