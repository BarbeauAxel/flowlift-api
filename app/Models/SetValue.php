<?php

namespace App\Models;

use App\Models\Concerns\HasCompositeKey;
use Database\Factories\SetValueFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Valeur d'une grandeur sur une série (table set_values, clé (set_id, metric_id)) : 80 kg, 45 s…
 *
 * @property string $set_id
 * @property string $metric_id
 * @property string $value numeric(10,3), lu sous forme de chaîne exacte (« 80.000 »)
 */
final class SetValue extends Model
{
    use HasCompositeKey;

    /** @use HasFactory<SetValueFactory> */
    use HasFactory;

    protected $primaryKey = 'set_id';

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = ['set_id', 'metric_id', 'value'];

    public function compositeKey(): array
    {
        return ['set_id', 'metric_id'];
    }

    protected function casts(): array
    {
        return ['value' => 'decimal:3'];
    }

    /** @return BelongsTo<Set, $this> */
    public function set(): BelongsTo
    {
        return $this->belongsTo(Set::class);
    }

    /** @return BelongsTo<Metric, $this> */
    public function metric(): BelongsTo
    {
        return $this->belongsTo(Metric::class);
    }
}
