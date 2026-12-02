<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'inquiry_message_id',
    'original_filename',
    'stored_filename',
    'storage_path',
    'mime_type',
    'file_size',
])]
class InquiryMessageAttachment extends Model
{
    public const UPDATED_AT = null;

    /**
     * @return BelongsTo<InquiryMessage, $this>
     */
    public function inquiryMessage(): BelongsTo
    {
        return $this->belongsTo(InquiryMessage::class);
    }
}
