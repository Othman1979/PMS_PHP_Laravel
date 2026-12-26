<?php

namespace App\Models;

use App\Models\Concerns\AnnouncesChanges;
use App\Models\Concerns\Numbered;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['name', 'part_number', 'manufacturer', 'unit', 'quantity', 'unit_cost', 'minimum_quantity', 'is_food_grade', 'food_grade_certificate_url'])]
class SparePart extends Model
{
    use AnnouncesChanges, Numbered;

    protected static function numbering(): array
    {
        return ['column' => 'part_number', 'series' => 'SP-', 'digits' => 4];
    }

    protected function casts(): array
    {
        return ['unit_cost' => 'decimal:2', 'quantity' => 'integer', 'minimum_quantity' => 'integer', 'is_food_grade' => 'boolean'];
    }

    public function isLow(): bool
    {
        return $this->quantity <= $this->minimum_quantity;
    }
}
