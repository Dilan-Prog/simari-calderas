<?php

namespace App\Http\Controllers\Backend\BlogV2;

use App\Models\BlogPost;
use App\Models\SystemLog;
use App\Models\User;
use App\Support\LogisticsV2\Grid;
use App\Support\SapDate;

/** Pestaña «Historial» del artículo, desde Auditoría: los cambios de estado se cuentan con sus palabras. */
class Timeline
{
    private const LABELS = [
        'title' => 'el título', 'slug' => 'el slug (URL)', 'category_id' => 'la categoría', 'author_user_id' => 'el autor', 'excerpt' => 'el extracto', 'content' => 'el cuerpo',
        'cover_image_url' => 'la portada', 'cover_image_alt' => 'el ALT de la portada', 'published_at' => 'la fecha de publicación', 'seo_title' => 'el título SEO',
        'seo_description' => 'la meta descripción', 'products' => 'los productos relacionados', 'tags' => 'las etiquetas',
    ];

    private const STATUS = ['draft' => 'Pasó a borrador', 'review' => 'Envió a revisión', 'scheduled' => 'Programó la publicación', 'published' => 'Publicó el artículo'];

    public static function for(BlogPost $post): array
    {
        $logs = SystemLog::where('entity_type', 'blog_post')->where('entity_id', $post->id)->orderByDesc('performed_at')->orderByDesc('id')->limit(100)->get();
        $users = User::whereIn('id', $logs->pluck('performed_by_user_id')->filter()->unique())->get(['id', 'first_name', 'last_name'])->keyBy('id');

        return $logs->map(fn ($l) => [
            SapDate::dt($l->performed_at),
            isset($users[$l->performed_by_user_id]) ? Grid::userName($users[$l->performed_by_user_id]) : 'Sistema',
            self::text($l->action, (array) ($l->new_value ?? [])),
            ['created' => '#15803d', 'deleted' => '#b91c1c'][$l->action] ?? '#2563eb',
        ])->all();
    }

    private static function text(string $action, array $new): string
    {
        if ($action === 'created') {
            return 'Creó el artículo';
        }
        if ($action === 'deleted') {
            return 'Lo envió a la papelera';
        }
        if (array_key_exists('deleted_at', $new)) {
            return 'Lo restauró de la papelera';
        }
        $status = self::STATUS[$new['status'] ?? ''] ?? null;
        if ($status) {
            unset($new['published_at']);
        }
        $names = array_values(array_intersect_key(self::LABELS, $new));
        $list = count($names) > 1 ? implode(', ', array_slice($names, 0, -1)) . ' y ' . end($names) : ($names[0] ?? '');

        return $status ? $status . ($list ? ' y cambió ' . $list : '') : ($list ? 'Cambió ' . $list : 'Actualizó el artículo');
    }
}
