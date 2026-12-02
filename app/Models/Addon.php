<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Addon extends Model
{
    public const CUSTOM_DOMAIN = 'custom_domain';

    public const IDPOS = 'idpos_integration';

    public const ORYVO_APP = 'oryvo_app';

    public const ENTERPRISE_APP = 'enterprise_app';

    protected function casts(): array
    {
        return ['active' => 'boolean'];
    }
}
