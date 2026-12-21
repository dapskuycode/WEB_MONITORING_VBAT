<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AccessRuleEmail extends Model
{
    public $timestamps = false;

    protected $fillable = ['access_rule_id', 'email', 'created_at', 'confirmed_user_id', 'confirmed_by', 'confirmed_at', 'google_conflict_at'];

    protected $casts = ['created_at' => 'datetime', 'confirmed_at' => 'datetime', 'google_conflict_at' => 'datetime'];
}
