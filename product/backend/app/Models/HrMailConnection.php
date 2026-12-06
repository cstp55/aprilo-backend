<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Crypt;

class HrMailConnection extends Model
{
    use HasUuids;

    protected $fillable = [
        'organization_id',
        'provider',
        'email_address',
        'imap_host',
        'imap_port',
        'encryption',
        'username',
        'password_encrypted',
        'mailbox_folder',
        'webhook_secret',
        'sync_enabled',
        'status',
        'hr_read_approved_by',
        'hr_read_approved_at',
        'last_synced_at',
        'last_error',
    ];

    protected $hidden = [
        'password_encrypted',
    ];

    protected $casts = [
        'imap_port' => 'integer',
        'sync_enabled' => 'boolean',
        'hr_read_approved_at' => 'datetime',
        'last_synced_at' => 'datetime',
    ];

    public function organization(): BelongsTo
    {
        return $this->belongsTo(Organization::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'hr_read_approved_by');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(HrMailMessage::class, 'mail_connection_id')->latest('received_at');
    }

    public function setPlainPassword(string $plain): void
    {
        $this->password_encrypted = Crypt::encryptString($plain);
    }

    public function getDecryptedPassword(): ?string
    {
        if (! $this->password_encrypted) {
            return null;
        }

        try {
            return Crypt::decryptString($this->password_encrypted);
        } catch (\Throwable) {
            return null;
        }
    }

    public function isReadApproved(): bool
    {
        return $this->hr_read_approved_at !== null;
    }
}
