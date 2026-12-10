<?php

declare(strict_types=1);

namespace App\Modules\Sos\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * ADR-008 per-recipient tracking of SOS messages.
 *
 * @property int $id
 * @property string $sos_id
 * @property string $event requested|acknowledged|closed
 * @property string $channel sms|push
 * @property string $recipient_type contact|device
 * @property string|null $recipient_id
 * @property string $status pending|sent|failed|skipped
 * @property int $attempts
 * @property string|null $last_error_code
 */
final class SosNotification extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return ['attempts' => 'integer'];
    }
}
