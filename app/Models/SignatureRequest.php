<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;
use Spatie\MediaLibrary\HasMedia;
use Spatie\MediaLibrary\InteractsWithMedia;

/**
 * Link / QR code with which the customer signs an offer digitally, and afterwards the record
 * of the signature (who, when, how, which document). A new offer is accepted or declined, an
 * offer accepted on paper before is confirmed. Files (private): the signature as PNG and the
 * signed PDF (offer + DPA + record).
 */
class SignatureRequest extends Model implements HasMedia
{
    use InteractsWithMedia;

    public const DECISIONS = [
        'accepted' => 'Digital angenommen',
        'confirmed' => 'Digital bestätigt',
        'declined' => 'Abgelehnt',
    ];

    public const METHODS = [
        'link' => 'Online über Link / QR-Code',
        'onsite' => 'Vor Ort auf dem Gerät des Auftragnehmers',
    ];

    /**
     * @var array<int, string>
     */
    protected $fillable = ['expires_at'];

    /**
     * @var array<int, string>
     */
    protected $hidden = ['ip', 'user_agent'];

    protected function casts(): array
    {
        return [
            'expires_at' => 'datetime',
            'first_viewed_at' => 'datetime',
            'last_viewed_at' => 'datetime',
            'revoked_at' => 'datetime',
            'locked_at' => 'datetime',
            'decided_at' => 'datetime',
            'includes_dpa' => 'boolean',
            'protocol' => 'array',
        ];
    }

    public static function newToken(): string
    {
        do {
            $token = Str::random(24);
        } while (self::where('token', $token)->exists());

        return $token;
    }

    public function registerMediaCollections(): void
    {
        $this->addMediaCollection('signature')
            ->singleFile()
            ->useDisk('local')
            ->acceptsMimeTypes(['image/png']);

        $this->addMediaCollection('signed')
            ->singleFile()
            ->useDisk('local')
            ->acceptsMimeTypes(['application/pdf']);
    }

    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    public function url(): string
    {
        return route('sign.show', $this->token);
    }

    public function isDecided(): bool
    {
        return $this->decision !== null;
    }

    public function isSigned(): bool
    {
        return in_array($this->decision, ['accepted', 'confirmed'], true);
    }

    /**
     * What the link does right now: sign (open offer) | confirm (accepted on paper) |
     * done (decided through this link) | accepted | declined (decided otherwise) | expired | withdrawn
     * | locked (blocked for now, the offer stays open)
     */
    public function state(): string
    {
        $offer = $this->offer;

        return match (true) {
            $this->isDecided() => 'done',
            $this->revoked_at !== null, $offer->withdrawn_at !== null => 'withdrawn',
            $this->locked_at !== null => 'locked',
            $offer->declined_at !== null => 'declined',
            $offer->accepted_at !== null => $this->expires_at && $this->expires_at->isPast() ? 'expired' : 'confirm',
            $offer->valid_until->lt(today()) => 'expired',
            default => 'sign',
        };
    }

    /**
     * File name like "Angebot A-2026-003-Musterfirma GmbH-unterschrieben.pdf".
     */
    public function signedFileName(): string
    {
        return str_replace('.pdf', '-unterschrieben.pdf', $this->offer->fileName());
    }
}
