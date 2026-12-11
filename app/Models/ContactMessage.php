<?php

namespace App\\Models;

use Illuminate\\Database\\Eloquent\\Model;
use Illuminate\\Database\\Eloquent\\Relations\\BelongsTo;

class ContactMessage extends Model
{
    protected $fillable = [
        'name', 'mobile', 'email', 'subject', 'message', 'is_read',
        'admin_reply', 'replied_by', 'replied_at',
    ];

    protected function casts(): array
    {
        return ['is_read' => 'boolean', 'replied_at' => 'datetime'];
    }

    public function replier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'replied_by');
    }
}
