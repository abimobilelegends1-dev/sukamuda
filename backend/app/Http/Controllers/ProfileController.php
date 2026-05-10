<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Article;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ProfileController extends Controller
{
    public function index(Request $request)
    {
        try {
            $user = $request->user();

            if (!$user) {
                return response()->json(['message' => 'User tidak ditemukan'], 401);
            }

            // ⚡ PERBAIKAN PERFORMA: Pisah query per status agar tidak membebani memori
            // Hanya ambil kolom yang dibutuhkan untuk list (tanpa 'content')
            $baseQuery = Article::where('user_id', $user->id)->select('id', 'title', 'slug', 'category', 'image', 'summary', 'status', 'created_at', 'updated_at');

            $posts    = (clone $baseQuery)->where('status', 'approved')->latest()->get();
            $drafts   = (clone $baseQuery)->where('status', 'draft')->latest()->get();
            $pending  = (clone $baseQuery)->where('status', 'pending')->latest()->get();
            $rejected = (clone $baseQuery)->where('status', 'rejected')->latest()->get();

            // Load favorites dengan data user (author) sekaligus
            $favorites = $user->favorites()
                ->select('articles.id', 'title', 'slug', 'category', 'image', 'summary', 'status', 'articles.user_id', 'articles.created_at', 'articles.updated_at')
                ->with('user:user_id,name') // Load relasi user untuk nama author
                ->get();

            $data = [
                'name'       => $user->name,
                'email'      => $user->email,
                'bio'        => $user->bio ?? '',
                'profession' => $user->profession ?? '',
                'schoolName' => $user->school_name ?? '',
                'interests'  => is_array($user->interests) ? $user->interests : [],
                'avatar'     => $user->avatar ? asset('storage/' . $user->avatar) : null,
                
                // Kirim data yang sudah diformat
                'posts'      => $this->formatArticles($posts),
                'drafts'     => $this->formatArticles($drafts),
                'pending'    => $this->formatArticles($pending),
                'rejected'   => $this->formatArticles($rejected),
                'favorites'  => $this->formatArticles($favorites),
            ];

            return response()->json(['message' => 'Success', 'data' => $data]);

        } catch (\Exception $e) {
            Log::error("Profile Index Error: " . $e->getMessage());
            return response()->json(['message' => 'Terjadi kesalahan pada server'], 500);
        }
    }

    public function update(Request $request)
    {
        try {
            // 1. Validasi input (Max file disamakan dengan frontend: 5120 KB = 5MB)
            $validated = $request->validate([
                'name'       => 'required|string|max:255',
                'bio'        => 'nullable|string|max:500',
                'profession' => 'nullable|string|max:100',
                'schoolName' => 'nullable|string|max:100',
                'interests'  => 'nullable|array',
                'avatarFile' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:5120', 
            ]);

            $user = $request->user();

            // 🛡️ PERBAIKAN KEAMANAN: Sanitasi XSS (Bersihkan tag HTML berbahaya)
            $user->name       = strip_tags($request->name);
            $user->bio        = strip_tags($request->bio);
            $user->profession = strip_tags($request->profession);
            $user->school_name = strip_tags($request->schoolName);
            
            // 3. Update interests (Pastikan isinya aman)
            if ($request->has('interests') && is_array($request->interests)) {
                $safeInterests = array_filter($request->interests, fn($item) => is_string($item));
                $user->interests = array_map('strip_tags', $safeInterests); 
            }
            
            // 4. Handle Upload Avatar
            if ($request->hasFile('avatarFile')) {
                if ($user->avatar) {
                    Storage::disk('public')->delete($user->avatar);
                }
                $fileName = Str::uuid() . '.' . $request->file('avatarFile')->extension();
                $path = $request->file('avatarFile')->storeAs('avatars', $fileName, 'public');
                $user->avatar = $path;
            }

            $user->save();

            // 5. Kirim ulang data profil terbaru
            return $this->index($request);

        } catch (\Illuminate\Validation\ValidationException $e) {
            return response()->json(['message' => 'Validasi gagal', 'errors' => $e->errors()], 422);
        } catch (\Exception $e) {
            Log::error("Profile Update Error: " . $e->getMessage());
            return response()->json(['message' => 'Gagal update profil'], 500);
        }
    }

    /**
     * Helper function untuk format array artikel
     */
    private function formatArticles($articles)
    {
        if (!$articles || $articles->isEmpty()) {
            return [];
        }

        $formatted = [];
        foreach ($articles as $article) {
            if (!$article) continue;

            try {
                // ✅ PERBAIKAN: Cek nama author secara aman
                $authorName = null;
                if ($article->relationLoaded('user') && $article->user) {
                    $authorName = $article->user->name;
                } elseif (isset($article->user_id)) {
                    // Fallback: Jika relasi tidak ke-load, langsung ambil dari DB (jarang terjadi)
                    $authorName = User::where('id', $article->user_id)->value('name');
                }

                $formatted[] = [
                    'id'        => $article->id,
                    'title'     => $article->title ?? 'Tanpa Judul',
                    'slug'      => $article->slug ?? '',
                    'category'  => $article->category ?? 'Umum',
                    'image'     => !empty($article->image) 
                                    ? (filter_var($article->image, FILTER_VALIDATE_URL) ? $article->image : asset('storage/' . $article->image)) 
                                    : null,
                    'summary'   => $article->summary ?? '',
                    'status'    => $article->status,
                    'author'    => ['name' => $authorName], // Ini yang dibaca oleh React: fav.author?.name
                    'createdAt' => $article->created_at,
                    'updatedAt' => $article->updated_at,
                ];
            } catch (\Exception $e) {
                continue;
            }
        }

        return array_values($formatted);
    }
}