<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\SubUnit;
use Illuminate\Http\Request;

class ProfileController extends Controller
{
    public function update(Request $request)
    {
        $user = $request->user();

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $user->update($data);

        return response()->json([
            'user' => $user->only(['id', 'name', 'email', 'role', 'phone']),
        ]);
    }

    public function updateResident(Request $request, SubUnit $unit)
    {
        $user = $request->user();

        abort_unless(
            $user->isHouseowner() && (int) $unit->houseowner_id === (int) $user->id,
            403
        );

        $resident = $unit->resident;
        abort_if(! $resident, 404, 'No resident assigned to this unit.');

        $data = $request->validate([
            'name' => ['sometimes', 'string', 'max:120'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:30'],
        ]);

        $resident->update($data);

        return response()->json([
            'resident' => $resident->only(['id', 'name', 'email', 'phone']),
        ]);
    }
}
