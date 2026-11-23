<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['facility_id', 'patient_notification_id', 'event_key', 'channel', 'provider', 'recipient_type', 'recipient_id', 'recipient_label', 'status', 'attempts', 'provider_message_id', 'last_error', 'attempted_at', 'sent_at', 'failed_at'])]
class NotificationDelivery extends Model
{
    public function facility(): BelongsTo
    {
        return $this->belongsTo(Facility::class);
    }

    public function patientNotification(): BelongsTo
    {
        return $this->belongsTo(PatientNotification::class);
    }

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'attempts' => 'integer',
            'attempted_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
