<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Addon extends Model
{
    protected $attributes = ['active' => true];

    public const CUSTOM_DOMAIN = 'custom_domain';

    public const IDPOS = 'idpos_integration';

    public const OVYLY_APP = 'ovyly_app';

    public const ENTERPRISE_APP = 'enterprise_app';

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
