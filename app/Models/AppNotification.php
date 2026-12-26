<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppNotification extends Model
{
    protected $table = 'app_notifications';

    protected $fillable = [
        'user_id',
        'type',
        'title',
        'message',
        'link',
        'data',
        'read_at',
    ];

    protected $casts = [
        'data' => 'array',
        'read_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        // Chaque notification de la cloche part aussi sur les appareils du destinataire (après la réponse).
        static::created(fn (self $notification) => \App\Services\Notifications\PushNotifications::planifier($notification));
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'user_id', 'idUtilisateur');
    }
}
