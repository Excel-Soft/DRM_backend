<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class FbPostController extends Controller
{
    public function index()
    {
        $userAccessToken = env('FB_USER_ACCESS_TOKEN', 'EAARNoOoGom4BOZBzBNpUGjIFpBuZBCZBlhvPnSh3N4MZAVQuOPc3AZBwgxmJAQ6ndZBtya7zd2seNRtzpHzm3lZC1hYyFxhjrRLmmlxPrZB5arPyMLRN6nFzUnhYZCNxkMnRA1OTH2kyX3w82PG1B6q2gCIEXbIaloucpzcnggQ2197hZBDYCk4i6qbiWK84oYK2iHtknG2b0c5ZCe78dkp8pUZD');
        $pageId = env('FB_PAGE_ID', '121081304426594');

        if (!$userAccessToken || !$pageId) {
            return response()->json(['error' => 'Facebook credentials are not configured.'], 200);
        }

        try {
            // 1. Get the user data
            $userResponse = Http::get("https://graph.facebook.com/v12.0/me", [
                'fields' => 'id,name,picture,email',
                'access_token' => $userAccessToken
            ]);

            if ($userResponse->failed()) {
                return response()->json(['error' => 'Failed to fetch user data from Facebook.', 'details' => $userResponse->json()], 200);
            }

            $userData = $userResponse->json();

            // 2. Get the pages managed by the user
            $accountsResponse = Http::get("https://graph.facebook.com/v12.0/me/accounts", [
                'access_token' => $userAccessToken
            ]);

            if ($accountsResponse->failed()) {
                return response()->json(['error' => 'Failed to fetch user accounts from Facebook.', 'details' => $accountsResponse->json()], 200);
            }

            $pages = $accountsResponse->json()['data'] ?? [];
            $pageAccessToken = null;

            foreach ($pages as $page) {
                if ($page['id'] == $pageId) {
                    $pageAccessToken = $page['access_token'];
                    break;
                }
            }

            if (!$pageAccessToken) {
                return response()->json(['error' => 'Page access token not found for the specified page ID.'], 200);
            }

            // 3. Get the posts of the page
            $postsResponse = Http::get("https://graph.facebook.com/v12.0/{$pageId}/posts", [
                'access_token' => $pageAccessToken,
                'fields' => 'id,message,created_time,full_picture'
            ]);

            if ($postsResponse->failed()) {
                return response()->json(['error' => 'Failed to fetch page posts from Facebook.', 'details' => $postsResponse->json()], 200);
            }

            $postsData = $postsResponse->json()['data'] ?? [];

            return response()->json([
                'user' => $userData,
                'posts' => $postsData
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => 'An error occurred while communicating with Facebook.', 'message' => $e->getMessage()], 200);
        }
    }
}
