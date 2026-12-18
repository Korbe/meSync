<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Customer extends Model
{
    /** @use HasFactory<\Database\Factories\CustomerFactory> */
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'title_prefix',
        'first_name',
        'last_name',
        'title_suffix',
        'company_name',
        'company_suffix',
        'street',
        'zip',
        'city',
        'country',
        'email',
        'phone',
        'uid_number',
        'notes',
        'interests',
        'newsletter_opt_out_at',
    ];

    protected function casts(): array
    {
        return [
            'interests' => 'array',
            'newsletter_opt_out_at' => 'datetime',
        ];
    }

    /**
     * The accessors to append to the model's array form.
     *
     * @var array<int, string>
     */
    protected $appends = [
        'full_name',
        'company',
        'display_name',
    ];

    /**
     * Has a maintenance contract (hosting care: we process his data) but no data processing
     * agreement signed digitally yet.
     */
    public function scopeWithoutDpa(\Illuminate\Database\Eloquent\Builder $query): void
    {
        $query->whereHas('maintenanceContracts')
            ->whereDoesntHave('offers.signatureRequests', fn ($query) => $query->where('includes_dpa', true)->whereIn('decision', ['accepted', 'confirmed']));
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function maintenanceContracts(): HasMany
    {
        return $this->hasMany(MaintenanceContract::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    /**
     * Snapshot of the address block stored on invoices,
     * e.g. name "Markus Kirisits - FCG Villach".
     *
     * @return array<string, string|null>
     */
    public function toRecipient(): array
    {
        return [
            'name' => implode(' - ', array_filter([$this->full_name, $this->company])),
            'street' => $this->street,
            'zip' => $this->zip,
            'city' => $this->city,
            'country' => $this->country,
            'uid_number' => $this->uid_number,
        ];
    }

    /**
     * Contact card (vCard 3.0, read by iPhone and Android) to save the customer on the phone.
     * Internal notes stay out.
     */
    public function toVcard(): string
    {
        $escape = fn (?string $value) => str_replace(["\\", "\r\n", "\n", ',', ';'], ["\\\\", '\n', '\n', '\,', '\;'], (string) $value);

        $lines = array_filter([
            'BEGIN:VCARD',
            'VERSION:3.0',
            'N:'.implode(';', array_map($escape, [$this->last_name, $this->first_name, '', $this->title_prefix, $this->title_suffix])),
            'FN:'.$escape($this->display_name),
            $this->company ? 'ORG:'.$escape($this->company) : null,
            $this->phone ? 'TEL;TYPE=CELL:'.$escape($this->phone) : null,
            $this->email ? 'EMAIL;TYPE=INTERNET:'.$escape($this->email) : null,
            $this->street || $this->city
                ? 'ADR;TYPE=WORK:'.implode(';', array_map($escape, ['', '', $this->street, $this->city, '', $this->zip, $this->country]))
                : null,
            'END:VCARD',
        ]);

        return implode("\r\n", $lines)."\r\n";
    }

    /**
     * Name with titles, e.g. "Dr. Max Mustermann, MSc".
     */
    protected function fullName(): Attribute
    {
        return Attribute::get(function () {
            $name = trim(implode(' ', array_filter([$this->title_prefix, $this->first_name, $this->last_name])));

            if ($name !== '' && $this->title_suffix) {
                $name .= ', '.$this->title_suffix;
            }

            return $name;
        });
    }

    /**
     * Company with legal form, e.g. "Musterfirma GmbH".
     */
    protected function company(): Attribute
    {
        return Attribute::get(fn () => trim(implode(' ', array_filter([$this->company_name, $this->company_suffix]))));
    }

    /**
     * Best name to show in lists: the person, or the company if there is no person.
     */
    protected function displayName(): Attribute
    {
        return Attribute::get(fn () => $this->full_name ?: $this->company);
    }
}
