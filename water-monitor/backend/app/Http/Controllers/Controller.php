<?php

namespace App\Http\Controllers;

use App\Models\SubUnit;

abstract class Controller
{
    protected function authorizeUnit(SubUnit $unit): void
    {
        $user = auth()->user();

        abort_unless($user && $unit->isAccessibleBy($user), 403);
    }
}
