<?php

namespace App\Models;

use App\Models\Concerns\ScopesToCurrentInstitution;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstitutionProfessorProfile extends Model
{
    use ScopesToCurrentInstitution;

    protected $fillable = [
        'institution_id',
        'professor_id',
        'institutional_id',
        'school',
        'career',
    ];

    protected static function institutionIdColumn(): ?string
    {
        return 'institution_id';
    }

    public function setInstitutionalIdAttribute($value): void
    {
        $this->attributes['institutional_id'] = filled($value)
            ? mb_strtoupper(trim((string) $value))
            : null;
    }

    public function setSchoolAttribute($value): void
    {
        $this->attributes['school'] = filled($value)
            ? mb_strtoupper(trim((string) $value))
            : null;
    }

    public function setCareerAttribute($value): void
    {
        $this->attributes['career'] = filled($value)
            ? mb_strtoupper(trim((string) $value))
            : null;
    }

    public function institution(): BelongsTo
    {
        return $this->belongsTo(Institution::class);
    }

    public function professor(): BelongsTo
    {
        return $this->belongsTo(Professor::class);
    }
}
