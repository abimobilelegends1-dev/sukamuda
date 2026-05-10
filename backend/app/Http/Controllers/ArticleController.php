<?php

namespace App\Http\Controllers;

use App\Models\Article;
use App\Models\ArticleLike;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class ArticleController extends Controller
{
    /**
     * Helper untuk mengubah path gambar menjadi URL lengkap
     */
    private function transformArticles($articles)
    {
        $articles->getCollection()->transform(function ($article) {
            if ($article->image) {
                if (!filter_var($article->image, FILTER_VALIDATE_URL)) {
                    $article->image = asset('storage/' . $article->image);
                }
            }
            return $article;
        });
        return $articles;
    }

    public function index(Request $request)
    {
        $query = Article::with('user')->withCount('likes');

        if ($request->has('search') && $request->search != '') {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                try {
                    $q->whereFullText('title', $search);
                } catch (\Exception $e) {
                    $q->where('title', 'LIKE', "%{$search}%");
                }
                $q->orWhereHas('user', function($u) use ($search) {
                    $u->where('name', 'LIKE', "%{$search}%");
                });
            });
        }

        if ($request->has('status') && $request->status != 'all') {
            $query->where('status', $request->status);
        }

        if ($request->has('category') && $request->category != 'all') {
            $query->where('category', $request->category);
        }

        $articles = $query->latest()->paginate(15);
        return response()->json($this->transformArticles($articles));
    }

    public function getPublicArticles(Request $request)
    {
        $user = $request->user('sanctum');
        $query = Article::where('status', 'approved')->with('user')->withCount('likes');

        if ($user) {
            $query->withExists(['likes as is_liked_by_user' => function ($q) use ($user) {
                $q->where('user_id', $user->id);
            }]);
        }

        $articles = $query->latest()->paginate(50);
        $this->transformArticles($articles); // Panggil transform
        return response()->json($articles->items())->header('Cache-Control', 'no-store, no-cache, must-revalidate');
    }

    public function getTrendingArticles(Request $request)
    {
        $user = $request->user('sanctum');
        $articles = Article::where('status', 'approved')
            ->with('user')
            ->withCount(['likes', 'comments'])
            ->select('id', 'title', 'slug', 'category', 'summary', 'image', 'user_id', 'views', 'created_at', 'updated_at')
            ->addSelect(DB::raw('((SELECT COUNT(*) FROM article_likes WHERE article_likes.article_id = articles.id) * 3) + (views) as popularity_score')) // Komentar dihapus dari score
            ->orderByDesc('popularity_score')
            ->paginate(20);

        $articles->getCollection()->each(function ($article) use ($user) {
            if ($article->image && !filter_var($article->image, FILTER_VALIDATE_URL)) {
                $article->image = asset('storage/' . $article->image);
            }
            if ($user) $article->is_liked_by_user = $article->likes()->where('user_id', $user->id)->exists();
        });

        return response()->json($articles->items());
    }

    /**
     * FUNGSI SIMPAN ARTIKEL BARU
     */
    public function store(Request $request)
    {
        // 🛡️ PERBAIKAN: Minimal judul 5 karakter (Anti Bot Spam) & Validasi ketat
        $request->validate([
            'title'    => 'required|string|min:5|max:255',
            'category' => 'required|string|max:100',
            'summary'  => 'nullable|string|max:500',
            'content'  => 'required|string|min:20', // Min 20 karakter agar tidak artikel sampah
            'image'    => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'status'   => 'nullable|string|in:draft,review,published,approved,pending'
        ]);

        $user = $request->user();
        $imagePath = $request->hasFile('image') ? $request->file('image')->store('articles', 'public') : null;

        $finalStatus = $request->status;
        if (!$finalStatus || $finalStatus === 'published' || $finalStatus === 'review') {
            $finalStatus = ($user->role === 'admin') ? 'approved' : 'pending';
        }

        // 🛡️ PERBAIKAN: Sanitasi XSS. Bersihkan tag HTML berbahaya dari judul & summary
        $cleanTitle = strip_tags($request->title);
        $cleanSummary = strip_tags($request->summary);

        $article = Article::create([
            'user_id'  => $user->id,
            'title'    => $cleanTitle,
            'slug'     => Str::slug($cleanTitle) . '-' . time(),
            'category' => $request->category,
            'summary'  => $cleanSummary,
            'content'  => $request->content, // Konten dibiarkan html tapi nanti saat render React pakai dangerouslySetInnerHTML yang aman
            'image'    => $imagePath,
            'status'   => $finalStatus,
            'tags'     => $request->tags,
            'views'    => 0
        ]);

        if ($article->image) {
            $article->image = asset('storage/' . $article->image);
        }

        Cache::flush();
        return response()->json(['message' => 'Berita berhasil dibuat!', 'data' => $article], 201);
    }

    /**
     * FUNGSI UPDATE ARTIKEL
     */
    public function update(Request $request, $id)
    {
        $article = Article::findOrFail($id);
        $user = $request->user();

        // Pastikan hanya pemilik atau admin yang bisa update
        if ($article->user_id !== $user->id && $user->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        $request->validate([
            'title'    => 'required|string|min:5|max:255',
            'category' => 'required|string|max:100',
            'summary'  => 'nullable|string|max:500',
            'content'  => 'required|string|min:20',
            'image'    => 'nullable|image|mimes:jpeg,png,jpg,webp,gif|max:5120',
            'status'   => 'nullable|string'
        ]);

        if ($request->hasFile('image')) {
            if ($article->image) {
                Storage::disk('public')->delete($article->image);
            }
            $article->image = $request->file('image')->store('articles', 'public');
        }

        // 🛡️ Sanitasi XSS
        $article->title = strip_tags($request->title);
        $article->category = strip_tags($request->category);
        $article->summary = strip_tags($request->summary);
        $article->content = $request->content;
        $article->tags = $request->tags;
        
        if ($request->has('status')) {
            $article->status = $request->status;
        }

        $article->save();
        Cache::flush();

        return response()->json(['message' => 'Berita berhasil diperbarui!', 'data' => $article]);
    }

    public function updateStatus(Request $request, $id)
    {
        $request->validate(['status' => 'required|in:approved,rejected,pending,draft']);
        $article = Article::findOrFail($id);
        $article->update(['status' => $request->status]);
        Cache::flush();
        return response()->json(['message' => 'Status berhasil diubah']);
    }

    public function destroy(Request $request, $id)
    {
        $article = Article::findOrFail($id);
        
        if ($article->user_id !== $request->user()->id && $request->user()->role !== 'admin') {
            return response()->json(['message' => 'Unauthorized'], 403);
        }

        if ($article->image) {
            Storage::disk('public')->delete($article->image);
        }

        $article->delete();
        Cache::flush();
        return response()->json(['message' => 'Artikel berhasil dihapus!']);
    }

    /**
     * 🛡️ PERBAIKAN: View Counter Aman (Anti Bot Refresh)
     * Bot tidak bisa menghantam API ini terus menerus untuk menaikkan view palsu.
     */
    public function incrementView(Request $request, $id)
    {
        $article = Article::findOrFail($id);
        
        // Cek apakah IP ini sudah melihat artikel ini dalam 1 jam terakhir (Session based)
        $viewKey = 'article_viewed_' . $article->id . '_' . $request->ip();

        if (!Cache::has($viewKey)) {
            $article->increment('views');
            // Simpan cache selama 1 jam (60 menit)
            Cache::put($viewKey, true, now()->addMinutes(60));
        }

        return response()->json(['views' => $article->views]);
    }

    public function toggleLike(Request $request, $id)
    {
        $user = $request->user();
        if (!$user) return response()->json(['message' => 'Unauthenticated'], 401);

        $like = ArticleLike::where('user_id', $user->id)->where('article_id', $id)->first();
        
        if ($like) {
            $like->delete();
            $status = 'unliked';
        } else {
            ArticleLike::create(['user_id' => $user->id, 'article_id' => $id]);
            $status = 'liked';
        }

        $likesCount = ArticleLike::where('article_id', $id)->count();

        return response()->json([
            'message' => 'Success',
            'status' => $status,
            'likes_count' => $likesCount
        ]);
    }
}