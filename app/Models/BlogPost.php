<?php

namespace App\Models;

use App\Support\BlogHtml;
use App\Support\UploadPath;
use App\Traits\LogsActivity;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Artículo del blog (/blog/{slug}). Es público si su estado es Publicado o Programado y su fecha ya llegó: un programado
 * aparece solo, sin tarea programada. El cuerpo se sanea siempre al asignarlo.
 */
class BlogPost extends Model
{
    use LogsActivity, SoftDeletes;

    /** estado guardado => [etiqueta, tono de la píldora] */
    public const STATUSES = [
        'draft' => ['Borrador', 'neu'],
        'review' => ['En revisión', 'warn'],
        'scheduled' => ['Programado', 'info'],
        'published' => ['Publicado', 'ok'],
    ];

    private static ?bool $ready = null;

    protected $fillable = [
        'author_user_id', 'category_id', 'title', 'slug', 'excerpt', 'content', 'cover_image_url', 'cover_image_alt',
        'status', 'published_at', 'seo_title', 'seo_description',
    ];

    protected $casts = ['published_at' => 'datetime', 'views_count' => 'integer'];

    protected static function logExcept(): array
    {
        return ['views_count'];
    }

    /** ¿Ya corrió la migración del blog? Sin ella, el sitio público y el sitemap siguen como si no hubiera blog. */
    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasColumn('blog_posts', 'deleted_at');
    }

    public static function forgetReady(): void
    {
        self::$ready = null;
    }

    public function setContentAttribute($html): void
    {
        $this->attributes['content'] = BlogHtml::clean($html) ?: null;
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(BlogCategory::class, 'category_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_user_id');
    }

    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(BlogTag::class, 'blog_post_tags', 'post_id', 'tag_id')->orderBy('blog_tags.name');
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Products::class, 'blog_post_products', 'post_id', 'product_id')->withPivot('sort_order')->orderBy('blog_post_products.sort_order');
    }

    public function scopePublic(Builder $q): Builder
    {
        return $q->whereIn('blog_posts.status', ['published', 'scheduled'])->where('blog_posts.published_at', '<=', now());
    }

    public function isPublic(?DateTimeInterface $at = null): bool
    {
        return in_array($this->status, ['published', 'scheduled'], true) && $this->published_at !== null && $this->published_at <= ($at ?? now());
    }

    /** Estado que se muestra: un programado cuya fecha ya llegó está publicado. */
    public function shownStatus(): string
    {
        return $this->status === 'scheduled' && $this->isPublic() ? 'published' : (isset(self::STATUSES[$this->status]) ? $this->status : 'draft');
    }

    /** Lo que le falta para poder publicarse: campo => mensaje. */
    public static function publishIssues(array $data): array
    {
        $out = [];
        if (BlogHtml::isEmpty($data['content'] ?? null)) {
            $out['content'] = 'Para publicar, escribe el cuerpo del artículo.';
        }
        if (trim((string) ($data['cover_image_url'] ?? '')) !== '' && trim((string) ($data['cover_image_alt'] ?? '')) === '') {
            $out['cover_image_alt'] = 'Para publicar, la imagen de portada necesita texto ALT.';
        }

        return $out;
    }

    public function coverUrl(): ?string
    {
        $u = trim((string) $this->cover_image_url);

        return $u === '' ? null : (preg_match('~^(https?:)?/~i', $u) ? $u : UploadPath::url($u));
    }

    public function readingMinutes(): int
    {
        $words = preg_match_all('/\S+/u', BlogHtml::text($this->content));

        return $words ? max(1, (int) ceil($words / 200)) : 0;
    }

    /** Suma una visita: total y del día. No guarda nada del visitante ni toca updated_at. */
    public function countView(): void
    {
        DB::table('blog_posts')->where('id', $this->id)->increment('views_count');
        DB::table('blog_post_daily_views')->upsert([['post_id' => $this->id, 'day' => now()->toDateString(), 'views' => 1]], ['post_id', 'day'], ['views' => DB::raw('views + 1')]);
    }

    /** Bitácora de lo que vive en tablas aparte (productos, etiquetas). */
    public function logRelated(string $key, array $old, array $new): void
    {
        if ($old !== $new) {
            static::writeActivityLog($this, 'updated', [$key => $old], [$key => $new]);
        }
    }
}
