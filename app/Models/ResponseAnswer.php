<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ResponseAnswer extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'response_id',
        'question_id',
        'question_option_id',
        'question_text_snapshot',
        'option_text_snapshot',
        'scale_value',
        'text_value',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'scale_value' => 'integer',
            'created_at' => 'datetime',
        ];
    }

    public function response(): BelongsTo
    {
        return $this->belongsTo(Response::class);
    }

    public function question(): BelongsTo
    {
        return $this->belongsTo(Question::class);
    }

    public function option(): BelongsTo
    {
        return $this->belongsTo(QuestionOption::class, 'question_option_id');
    }
}
