<?php

namespace Soukar\Larepo\Tests\Fixtures;

use Illuminate\Database\Eloquent\Model;

class CustomKeyItem extends Model
{
    protected $table = 'custom_key_items';

    protected $primaryKey = 'code';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['code', 'name'];
}
