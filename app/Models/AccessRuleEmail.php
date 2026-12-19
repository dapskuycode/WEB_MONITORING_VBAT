<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccessRuleEmail extends Model
{
    public $timestamps = false;

    protected $fillable = ['access_rule_id', 'email', 'created_at'];

    protected $casts = ['created_at' => 'datetime'];
}
