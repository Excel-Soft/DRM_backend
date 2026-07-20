<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\DrmSetting;
use Illuminate\Support\Facades\Validator;

class DrmPermissionController extends Controller
{
    public function index()
    {
        $settings = DrmSetting::orderBy('id', 'asc')->get();
        return response()->json($settings);
    }

    public function storeMenu(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'menu_title' => 'required|string|max:255',
            'icon' => 'nullable|string|max:255',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $menu = DrmSetting::create([
            'menu_title' => $request->menu_title,
            'icon' => $request->icon ?? '',
            'status' => 'active'
        ]);

        return response()->json(['message' => 'Menu added successfully', 'data' => $menu]);
    }

    public function storeSubUrl(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'set_main_menu' => 'required|exists:webxl_drm_setting,id',
            'menu_title_url' => 'required|string',
            'menu_url' => 'required|string',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $menu = DrmSetting::find($request->set_main_menu);
        $menu->update([
            'url_title' => $request->menu_title_url,
            'url' => $request->menu_url
        ]);

        return response()->json(['message' => 'Sub Url added successfully', 'data' => $menu]);
    }

    public function setPermission(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'menu' => 'required|array',
            'menu.*' => 'exists:webxl_drm_setting,id',
            'set_dep_perm' => 'required|array',
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $deps = implode(',', $request->set_dep_perm);

        DrmSetting::whereIn('id', $request->menu)->update([
            'dep' => $deps,
            'status' => 'active'
        ]);

        return response()->json(['message' => 'Permission set successfully']);
    }

    public function toggleStatus(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'status' => 'required|in:active,deactive'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $menu = DrmSetting::findOrFail($id);
        $menu->status = $request->status;
        $menu->save();

        return response()->json(['message' => 'Status updated successfully', 'data' => $menu]);
    }

    public function update(Request $request, $id)
    {
        $validator = Validator::make($request->all(), [
            'menu_title' => 'required|string|max:255',
            'icon' => 'nullable|string|max:255',
            'url_title' => 'nullable|string',
            'url' => 'nullable|string',
            'dep' => 'nullable|string',
            'allowed_role' => 'nullable|string'
        ]);

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $menu = DrmSetting::findOrFail($id);
        $menu->update([
            'menu_title' => $request->menu_title,
            'icon' => $request->icon ?? '',
            'url_title' => $request->url_title ?? '',
            'url' => $request->url ?? '',
            'dep' => $request->dep ?? '',
            'allowed_role' => $request->allowed_role ?? ''
        ]);

        return response()->json(['message' => 'Menu updated successfully', 'data' => $menu]);
    }

    public function destroy($id)
    {
        $menu = DrmSetting::findOrFail($id);
        $menu->delete();

        return response()->json(['message' => 'Menu deleted successfully']);
    }
}
