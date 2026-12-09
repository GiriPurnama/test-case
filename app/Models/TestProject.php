<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TestProject extends Model
{
    use HasFactory;

    protected $fillable = [
        'name',
        'application_name',
        'work_order',
        'brd_reference',
        'environment',
        'cover_color',
        'logo_path',
        'signoff',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'signoff' => 'array',
        ];
    }

    public function coverColor(): string
    {
        return $this->cover_color ?: '#1E3A5F';
    }

    public function signoffPerson(string $role, string $field): ?string
    {
        $value = $this->signoff[$role][$field] ?? null;

        return filled($value) ? (string) $value : null;
    }

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class);
    }
}
