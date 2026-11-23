<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

final class HouseholdMember extends Model
{
    use SoftDeletes;

    protected $fillable = ['household_id', 'homeowner_id', 'current_homeowner_id', 'full_name', 'relationship', 'date_of_birth', 'sex', 'residency_status', 'ended_at',
        'birthplace', 'rbi_contact_number', 'rbi_email', 'occupation', 'occupation_category', 'citizenship', 'civil_status', 'education_level', 'education_status', 'employment_status', 'school_status', 'is_pwd', 'is_ofw', 'is_solo_parent', 'is_indigenous', 'rbi_field_review', 'rbi_reviewed_values', 'rbi_reviewed_by', 'rbi_reviewed_at'];

    protected function casts(): array
    {
        return ['date_of_birth' => 'date', 'ended_at' => 'datetime', 'rbi_reviewed_at' => 'datetime', 'rbi_field_review' => 'array', 'rbi_reviewed_values' => 'array', 'is_pwd' => 'boolean', 'is_ofw' => 'boolean', 'is_solo_parent' => 'boolean', 'is_indigenous' => 'boolean'];
    }

    public function household()
    {
        return $this->belongsTo(Household::class)->withTrashed();
    }

    public function homeowner()
    {
        return $this->belongsTo(Homeowner::class)->withTrashed();
    }

    public function currentHomeowner()
    {
        return $this->belongsTo(Homeowner::class, 'current_homeowner_id')->withTrashed();
    }

    public function rbiReviewer()
    {
        return $this->belongsTo(User::class, 'rbi_reviewed_by');
    }
}
