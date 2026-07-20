<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Attribute;
use Illuminate\Http\Request;

class AttributeController extends Controller
{
    public function index($refId)
    {
        $attributes = Attribute::where('refId', $refId)->get();
        return response()->json([
            'success' => true,
            'data' => $attributes
        ]);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string',
            'refId' => 'required|integer',
            'time' => 'nullable|string',
        ]);

        $attribute = Attribute::create($request->only(['name', 'refId', 'time']));

        return response()->json([
            'success' => true,
            'message' => 'Attribute created successfully',
            'data' => $attribute
        ], 201);
    }

    public function update(Request $request, $id)
    {
        $request->validate([
            'name' => 'required|string',
            'time' => 'nullable|string',
        ]);

        $attribute = Attribute::findOrFail($id);
        $attribute->update($request->only(['name', 'time']));

        return response()->json([
            'success' => true,
            'message' => 'Attribute updated successfully',
            'data' => $attribute
        ]);
    }

    public function destroy($id)
    {
        $attribute = Attribute::findOrFail($id);
        $attribute->delete();

        return response()->json([
            'success' => true,
            'message' => 'Attribute deleted successfully'
        ]);
    }
}
