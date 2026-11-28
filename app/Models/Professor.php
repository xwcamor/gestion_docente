<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Professor extends Model
{
    protected $fillable = [
        'user_id',
        'institutional_id',
        'full_name',
        'school',
        'career',
    ];

    public function setCareerAttribute($value): void
    {
        $this->attributes['career'] = filled($value)
            ? mb_strtoupper(trim((string) $value))
            : null;
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function institutionProfiles(): HasMany
    {
        return $this->hasMany(InstitutionProfessorProfile::class);
    }

    public function institutionProfile(): HasOne
    {
        return $this->hasOne(InstitutionProfessorProfile::class);
    }

    /**
     * Keep legacy reads working while resolving institutional attributes from
     * the selected tenant. A missing tenant profile never falls back to another
     * institution's legacy values for an authenticated request.
     */
    protected function tenantProfileValue(string $attribute, mixed $legacyValue): mixed
    {
        if (!auth()->check()) {
            return $legacyValue;
        }

        $profile = $this->institutionProfile;

        return $profile ? $profile->getAttribute($attribute) : null;
    }

    public function getInstitutionalIdAttribute($value): ?string
    {
        return $this->tenantProfileValue('institutional_id', $value);
    }

    public function getSchoolAttribute($value): ?string
    {
        return $this->tenantProfileValue('school', $value);
    }

    public function getCareerAttribute($value): ?string
    {
        return $this->tenantProfileValue('career', $value);
    }

    public function cycles(): HasMany
    {
        return $this->hasMany(Cycle::class);
    }

    public function groups(): HasMany
    {
        return $this->hasMany(TeachingGroup::class);
    }

    public function courses(): HasMany
    {
        return $this->hasMany(Course::class);
    }

    public function fiveMinuteTalkTopics(): HasMany
    {
        return $this->hasMany(FiveMinuteTalkTopic::class)->orderBy('position');
    }

    public function holidays(): HasMany
    {
        return $this->hasMany(Holiday::class);
    }
}
