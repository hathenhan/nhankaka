<?php

namespace App\Http\Controllers\Content;

use App\Http\Controllers\Controller;
use App\Models\Post;
use App\Models\PostCategory;
use App\Services\Content\BlogProducts;
use App\Services\Content\PostContent;
use App\Services\Seo\ListingSeo;
use App\Services\Seo\MetaDefaults;
use App\Support\Media\ImageUrl;
use App\Support\Seo\Schema;
use App\Support\Seo\SeoData;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Blog: /tin-tuc (index), /tin-tuc/{slug} (post category first, then post).
 */
class PostController extends Controller
{
    public const PER_PAGE = 12;

    public function index(Request $request): View
    {
        $page = $this->pageNumber($request);
        $featured = $page === 1 ? $this->featured() : null;

        $posts = $this->listing(Post::query()->when($featured, fn ($q) => $q->whereKeyNot($featured->id)), $page);

        $seo = SeoData::make()
            ->title('Tin tức và tư vấn – kinh nghiệm chọn mua thiết bị')
            ->description('Tin tức, hướng dẫn sử dụng và tư vấn chọn mua ghế massage, máy chạy bộ, xe đạp tập, thiết bị chăm sóc sức khỏe từ Toshiko.')
            ->type('website');
        ListingSeo::apply($seo, $request, '/tin-tuc', $posts, []);
        $seo->schema(
            Schema::breadcrumb([['Trang chủ', '/'], ['Tin tức', '/tin-tuc']]),
            Schema::collectionPage('Tin tức và tư vấn', '/tin-tuc', 'Tin tức, hướng dẫn và tư vấn chọn mua thiết bị.'),
        );

        return view('content.blog.index', [
            'seo' => $seo,
            'category' => null,
            'categories' => $this->categories(),
            'featured' => $featured,
            'posts' => $posts,
            'breadcrumb' => [['Trang chủ', '/'], ['Tin tức', null]],
        ]);
    }

    public function show(Request $request, string $slug, PostContent $content, BlogProducts $products): View
    {
        $category = PostCategory::query()->active()->where('slug', $slug)->first();

        if ($category !== null) {
            return $this->category($request, $category);
        }

        $post = Post::query()->published()->with('category')->where('slug', $slug)->firstOrFail();

        return $this->post($post, $content, $products);
    }

    private function category(Request $request, PostCategory $category): View
    {
        $posts = $this->listing(Post::query()->where('post_category_id', $category->id), $this->pageNumber($request));

        $seo = SeoData::make()
            ->title(filled($category->meta_title) ? $category->meta_title : $category->name.' – tin tức và tư vấn')
            ->description(filled($category->meta_description)
                ? $category->meta_description
                : (filled($category->description) ? $category->description : $category->name.': bài viết tư vấn, hướng dẫn và kinh nghiệm chọn mua thiết bị từ Toshiko.'))
            ->type('website');
        ListingSeo::apply($seo, $request, $category->url, $posts, []);
        $seo->schema(
            Schema::breadcrumb([['Trang chủ', '/'], ['Tin tức', '/tin-tuc'], [$category->name, $category->url]]),
            Schema::collectionPage($category->name, $category->url, $category->description),
        );

        return view('content.blog.index', [
            'seo' => $seo,
            'category' => $category,
            'categories' => $this->categories(),
            'featured' => null,
            'posts' => $posts,
            'breadcrumb' => [['Trang chủ', '/'], ['Tin tức', '/tin-tuc'], [$category->name, null]],
        ]);
    }

    private function post(Post $post, PostContent $content, BlogProducts $products): View
    {
        $prepared = $content->prepare($post->content);
        $productCategory = $products->categoryFor($post);

        $related = Post::query()->published()->latestPublished()->with('category')
            ->whereKeyNot($post->id)
            ->when($post->post_category_id, fn ($q) => $q->where('post_category_id', $post->post_category_id))
            ->limit(6)->get();

        $breadcrumb = [['Trang chủ', '/'], ['Tin tức', '/tin-tuc']];

        if ($post->category?->is_active) {
            $breadcrumb[] = [$post->category->name, $post->category->url];
        }

        $breadcrumb[] = [$post->title, $post->url];

        $meta = MetaDefaults::forPost($post);
        $faqs = $this->faqs($post);

        $seo = SeoData::make()
            ->title(filled($post->meta_title) ? $post->meta_title : $meta->title)
            ->description(filled($post->meta_description) ? $post->meta_description : $meta->description)
            ->canonical($post->url)
            ->type('article')
            ->schema(Schema::article($post), Schema::breadcrumb($breadcrumb), Schema::faq($faqs));

        if (filled($post->image_path)) {
            $seo->image(ImageUrl::for($post->image_path, 1200));
        }

        $url = url($post->url);

        return view('content.blog.show', [
            'seo' => $seo,
            'post' => $post,
            'html' => $prepared['html'],
            'toc' => count($prepared['toc']) >= 2 ? $prepared['toc'] : [],
            'minutes' => $content->readingMinutes($post->content),
            'faqs' => $faqs,
            'related' => $related,
            'productCategory' => $productCategory,
            'products' => $products->forCategory($productCategory),
            'breadcrumb' => $breadcrumb,
            'share' => [
                'facebook' => 'https://www.facebook.com/sharer/sharer.php?u='.rawurlencode($url),
                'zalo' => 'https://zalo.me/share?url='.rawurlencode($url),
                'x' => 'https://twitter.com/intent/tweet?url='.rawurlencode($url).'&text='.rawurlencode($post->title),
                'url' => $url,
            ],
        ]);
    }

    /**
     * @return list<array{q: string, a: string}>
     */
    private function faqs(Post $post): array
    {
        $items = [];

        foreach ((array) $post->faqs as $faq) {
            $q = trim((string) ($faq['q'] ?? $faq['question'] ?? ''));
            $a = trim((string) ($faq['a'] ?? $faq['answer'] ?? ''));

            if ($q !== '' && $a !== '') {
                $items[] = ['q' => $q, 'a' => $a];
            }
        }

        return $items;
    }

    private function featured(): ?Post
    {
        return Post::query()->published()->latestPublished()->with('category')->first();
    }

    private function listing($query, int $page)
    {
        $posts = $query->published()->latestPublished()->with('category')
            ->paginate(self::PER_PAGE, ['*'], 'page', $page)
            ->withPath(request()->url());

        if ($page > 1 && $posts->isEmpty()) {
            abort(404);
        }

        return $posts;
    }

    private function categories()
    {
        return PostCategory::query()->active()->ordered()
            ->whereHas('posts', fn ($q) => $q->published())
            ->get();
    }

    private function pageNumber(Request $request): int
    {
        $page = $request->query('page', 1);

        return is_numeric($page) ? max(1, (int) $page) : 1;
    }
}
