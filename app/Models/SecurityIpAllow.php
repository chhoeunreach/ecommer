<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecurityIpAllow extends Model
{
    protected $table = 'security_ip_allowlist';

    protected $guarded = ['id'];
}
