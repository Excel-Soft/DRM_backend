<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\VideoCategory;
use App\Models\TrainingVideo;

class TrainingVideoController extends Controller
{
    public function getCategories()
    {
        // Fetch categories with their sub-categories, only active ones
        $categories = VideoCategory::where('category_status', 1)
            ->with(['subCategories' => function($query) {
                $query->where('category_status', 1)->orderBy('category_name', 'asc');
            }])
            ->orderBy('category_name', 'asc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $categories
        ]);
    }

    public function getVideos($subCategoryId)
    {
        $videos = TrainingVideo::where('sub_category_id', $subCategoryId)
            ->where('status', 'active')
            ->orderBy('order', 'asc')
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $videos
        ]);
    }
}
