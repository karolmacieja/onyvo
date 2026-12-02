<?php

namespace App\Models;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

class DesignFont extends Model
{
    use BelongsToCompany;
}
