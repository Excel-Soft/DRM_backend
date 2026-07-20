<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DrmAllowedIp;

class DrmAllowedIpController extends Controller
{
    public function index()
    {
        $ips = DrmAllowedIp::with('user:user_id,name')->orderBy('id', 'desc')->paginate(10);
        return response()->json($ips);
    }

    public function store(Request $request)
    {
        $request->validate([
            'allowed_ip' => 'required|ip',
            'location' => 'nullable|string|max:255',
            'browser' => 'nullable|string|max:255',
            'ip_user' => 'nullable|string|max:255',
        ]);

        $user_id = auth()->id(); // Or use a token-based user if not using standard auth

        // Fallback for user_id if standard auth not fully set up for API yet, just in case
        if (!$user_id) {
            $user_id = $request->header('X-User-Id') ?? 1; // Basic fallback or getting from header if passed
        }

        $ip = DrmAllowedIp::create([
            'created_by' => $user_id,
            'allowed_ip' => $request->allowed_ip,
            'location' => $request->location ?? '',
            'browser' => $request->browser ?? '',
            'ip_user' => $request->ip_user ?? '',
        ]);

        return response()->json(['message' => 'DRM IP added successfully', 'data' => $ip], 201);
    }

    public function destroy($id)
    {
        $ip = DrmAllowedIp::find($id);
        
        if (!$ip) {
            return response()->json(['message' => 'IP not found'], 404);
        }

        $ip->delete();

        return response()->json(['message' => 'IP deleted successfully']);
    }
}
