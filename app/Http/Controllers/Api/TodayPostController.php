<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use App\Models\SocialAccountPost;
use App\Models\SocialPostFollowup;
use Carbon\Carbon;

class TodayPostController extends Controller
{
    public function index()
    {
        $accounts = ['Webexcels', 'Welc', 'Ceo'];
        $platforms = ['Facebook', 'Instagram', 'Linkedin', 'Youtube', 'Tiktok'];
        $today = Carbon::today()->toDateString();
        
        $data = [];
        foreach ($accounts as $account) {
            $post = SocialAccountPost::where('account_type', $account)
                ->whereDate('create_at', $today)
                ->first();
                
            $accountData = [
                'account_type' => $account,
                'post' => $post,
                'platforms' => []
            ];
            
            if ($post) {
                foreach ($platforms as $platform) {
                    // Get aggregate stats
                    $likes = SocialPostFollowup::where('post_id', $post->id)
                        ->where('plat_form', $platform)
                        ->whereDate('create_at', $today)
                        ->where('likes', 'Yes')
                        ->count();
                        
                    $shares = SocialPostFollowup::where('post_id', $post->id)
                        ->where('plat_form', $platform)
                        ->whereDate('create_at', $today)
                        ->where('shares', 'Yes')
                        ->count();
                        
                    $comments = SocialPostFollowup::where('post_id', $post->id)
                        ->where('plat_form', $platform)
                        ->whereDate('create_at', $today)
                        ->where('comments', 'Yes')
                        ->count();
                        
                    $accountData['platforms'][$platform] = [
                        'stats' => [
                            'likes' => $likes,
                            'shares' => $shares,
                            'comments' => $comments,
                        ]
                    ];
                }
            }
            $data[] = $accountData;
        }
        
        return response()->json($data);
    }
    
    public function followups(Request $request)
    {
        $request->validate([
            'post_id' => 'required|integer',
            'platform' => 'required|string',
        ]);
        
        $today = Carbon::today()->toDateString();
        
        $followups = SocialPostFollowup::with('user')
            ->where('post_id', $request->post_id)
            ->where('plat_form', $request->platform)
            ->whereDate('create_at', $today)
            ->orderBy('id', 'desc')
            ->paginate(5);
            
        return response()->json($followups);
    }

    public function store(Request $request)
    {
        $request->validate([
            'account_type' => 'required|string|in:Webexcels,Welc,Ceo',
            'url_fb' => 'nullable|url',
            'insta_url' => 'nullable|url',
            'linkedin_url' => 'nullable|url',
            'youtube_url' => 'nullable|url',
            'tiktok_url' => 'nullable|url',
        ]);

        $post = SocialAccountPost::create([
            'account_type' => $request->account_type,
            'url_fb' => $request->url_fb ?? '',
            'insta_url' => $request->insta_url ?? '',
            'linkedin_url' => $request->linkedin_url ?? '',
            'youtube_url' => $request->youtube_url ?? '',
            'tiktok_url' => $request->tiktok_url ?? '',
            'create_at' => Carbon::now()
        ]);

        return response()->json(['message' => 'Post added successfully', 'post' => $post], 201);
    }
}
