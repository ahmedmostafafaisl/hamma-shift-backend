<?php

declare(strict_types=1);

namespace App\Modules\Identity\Jobs;

use App\Modules\Identity\Models\DataExport;
use App\Shared\Contracts\Notifier;
use App\Shared\Contracts\UserDataExporter;
use App\Shared\Health\HealthEncrypter;
use App\Shared\Notifications\NotificationMessage;
use App\Shared\Queue\Queues;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * ADR-007 data export (DL7, DL9): one JSON document from every module's exporter, encrypted with
 * the health key, kept for 72 hours. The user is told through the inbox.
 */
final class BuildDataExport implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly string $exportId)
    {
        $this->onQueue(Queues::LOW);
    }

    public function handle(HealthEncrypter $encrypter, Notifier $notifier): void
    {
        $export = DataExport::query()->find($this->exportId);

        if ($export === null || $export->status !== 'queued') {
            return;
        }

        $document = [
            'format' => 'hamma-shift-export/1',
            'generated_at' => now()->toIso8601ZuluString(),
            'user_id' => $export->user_id,
        ];

        /** @var iterable<UserDataExporter> $exporters */
        $exporters = app()->tagged(UserDataExporter::TAG);

        foreach ($exporters as $exporter) {
            $document[$exporter->section()] = $exporter->export($export->user_id);
        }

        $path = 'exports/'.$export->id.'.json.enc';
        Storage::disk(DataExport::DISK)->put($path, $encrypter->encrypt((string) json_encode($document, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR)));

        $export->forceFill([
            'status' => 'ready',
            'file_path' => $path,
            'ready_at' => now(),
            'expires_at' => now()->addHours(max(1, (int) config('identity.export_hours', 72))),
        ])->save();

        $notifier->notify($export->user_id, new NotificationMessage(
            category: 'account',
            type: 'account.export_ready',
            titleKey: 'identity::messages.export_ready_title',
            bodyKey: 'identity::messages.export_ready_body',
            private: true,
        ));
    }

    public function failed(?Throwable $e): void
    {
        DataExport::query()->whereKey($this->exportId)->where('status', 'queued')->update(['status' => 'failed']);
        Log::warning('Data export failed', ['export_id' => $this->exportId, 'exception' => $e === null ? null : $e::class]);
    }
}
