<?php

namespace App\Models;

use App\Support\UploadPath;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Foto del cliente en una reseña: vive fuera de public/ (UploadPath, carpeta review-photos) y pasa por la misma aprobación. */
class ReviewPhoto extends Model
{
    protected $fillable = ['product_review_id', 'path', 'original_name', 'size', 'sort'];

    public function review(): BelongsTo
    {
        return $this->belongsTo(ProductReview::class, 'product_review_id');
    }

    public function url(): ?string
    {
        return UploadPath::url($this->path);
    }
}
