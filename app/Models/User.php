<?php

namespace App\Models;

use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Support\Str;

#[Fillable(['name', 'email', 'password', 'theme', 'appearance'])]
#[Hidden(['password', 'remember_token', 'calendar_token', 'family_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->calendar_token ??= self::newCalendarToken();
        });
    }

    public static function newCalendarToken(): string
    {
        return Str::random(48);
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'family_planned_only' => 'boolean',
        ];
    }

    public function shiftTypes(): HasMany
    {
        return $this->hasMany(ShiftType::class)->orderBy('sort')->orderBy('id');
    }

    public function rotationRules(): HasMany
    {
        return $this->hasMany(RotationRule::class);
    }

    public function shifts(): HasMany
    {
        return $this->hasMany(Shift::class);
    }

    public function absences(): HasMany
    {
        return $this->hasMany(Absence::class);
    }

    public function freeWishes(): HasMany
    {
        return $this->hasMany(FreeWish::class);
    }

    public function planExceptions(): HasMany
    {
        return $this->hasMany(PlanException::class);
    }

    public function timesheets(): HasMany
    {
        return $this->hasMany(Timesheet::class);
    }

    public function missions(): HasMany
    {
        return $this->hasMany(Mission::class);
    }

    public function dutyOptions(): HasMany
    {
        return $this->hasMany(DutyOption::class)->orderBy('sort')->orderBy('id');
    }

    public function workRule(): HasOne
    {
        return $this->hasOne(WorkRule::class);
    }

    public function firstName(): string
    {
        return Str::before(trim($this->name), ' ');
    }
}
