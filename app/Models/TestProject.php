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
        'description',
    ];

    public function testCases(): HasMany
    {
        return $this->hasMany(TestCase::class);
    }
}
