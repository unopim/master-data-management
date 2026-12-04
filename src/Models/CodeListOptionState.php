<?php

namespace Webkul\MasterDataManagement\Models;

use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;

#[Table(name: 'mdm_code_list_option_states')]
class CodeListOptionState extends Model
{
    public $timestamps = false;
}
