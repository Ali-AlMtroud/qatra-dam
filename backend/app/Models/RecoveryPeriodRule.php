<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RecoveryPeriodRule extends Model
{
    protected $table = 'recovery_period_rule';

    protected $primaryKey = 'Rule_ID';

    public $timestamps = false;

    protected $guarded = ['Rule_ID'];
}
