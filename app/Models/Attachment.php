<?php

namespace App\Models;

use App\Models\Concerns\BelongsToClient;
use Database\Factories\AttachmentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A file attached to a card (ADR-36). The file is on the uploads disk at
 * {client UUID}/{card UUID}/{attachment UUID}.{ext}, under the disk's root (production/uploads in the
 * i2w-taskboard bucket). The name it was uploaded with is kept for downloads.
 */
class Attachment extends Model
{
    /** @use HasFactory<AttachmentFactory> */
    use BelongsToClient, HasFactory, HasUuids;

    public const DISK = 'uploads';

    /**
     * The largest file, in megabytes: 10 (ADR-36) unless UPLOADS_MAX_MB sets it lower, for a proxy in front that
     * allows less. PHP and nginx in the image allow a little more than 10 MB for the rest of the form.
     */
    public static function maxMegabytes(): int
    {
        return (int) config('filesystems.uploads_max_megabytes', 10);
    }

    public static function maxKilobytes(): int
    {
        return self::maxMegabytes() * 1024;
    }

    /**
     * Extensions that can be uploaded: screenshots and images, PDF and office documents. Never SVG or HTML,
     * which can carry scripts.
     *
     * @var list<string>
     */
    public const EXTENSIONS = [
        'png', 'jpg', 'jpeg', 'gif', 'webp',
        'pdf',
        'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'csv', 'txt',
    ];

    /**
     * Types shown as a small preview on the card.
     *
     * @var list<string>
     */
    public const PREVIEW_TYPES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /**
     * How long a download link stays valid.
     */
    public const LINK_MINUTES = 5;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'size_bytes' => 'integer',
        ];
    }

    /**
     * @return BelongsTo<Card, $this>
     */
    public function card(): BelongsTo
    {
        return $this->belongsTo(Card::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function isImage(): bool
    {
        return in_array($this->mime_type, self::PREVIEW_TYPES, true);
    }

    /**
     * Where a new file for the card goes on the uploads disk.
     */
    public static function pathFor(Card $card, string $attachmentId, string $extension): string
    {
        return "{$card->client_id}/{$card->getKey()}/{$attachmentId}.{$extension}";
    }
}
