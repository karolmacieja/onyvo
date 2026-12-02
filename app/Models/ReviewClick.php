<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class ReviewClick extends Model
{
    use BelongsToCompany;

    public const UPDATED_AT = null;
}
