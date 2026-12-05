<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['repair_ticket_id', 'sender_type', 'sender_name', 'body', 'attachment_path', 'rating', 'is_read'])]
class CustomerMessage extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'rating' => 'integer',
            'is_read' => 'boolean',
        ];
    }

    public function attachmentUrl(): ?string
    {
        return $this->attachment_path ? route('portal.messages.attachment', $this) : null;
    }

    /**
     * @return BelongsTo<RepairTicket, $this>
     */
    public function repairTicket(): BelongsTo
    {
        return $this->belongsTo(RepairTicket::class);
    }
}
