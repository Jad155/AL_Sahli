<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * مخالفة لقاعدة من قواعد الشغل (مخزون، سعر تحت التكلفة، زبون مطلوب، مدة الإرجاع...).
 * بتتحوّل بـ ApiResponse::fromException لرد:
 * { success:false, code:$status, message, data:{ error_code, errors? } }
 */
class BusinessException extends RuntimeException
{
    /**
     * @param  array<string, string|array<int, string>>|null  $errors  أخطاء على مستوى الحقول (اختياري)
     */
    public function __construct(
        string $message,
        public readonly string $errorCode,
        public readonly int $status = 422,
        public readonly ?array $errors = null,
    ) {
        parent::__construct($message);
    }

    /** الأخطاء بشكل { "field": ["msg"] } */
    public function errors(): ?array
    {
        if ($this->errors === null || $this->errors === []) {
            return null;
        }

        return collect($this->errors)
            ->map(fn ($messages) => array_values((array) $messages))
            ->all();
    }

    /**
     * نفس الخطأ بس مفاتيح الحقول صارت تحت بادئة، مثلاً quantity => items.3.quantity
     * (لما الخطأ يطلع من بند ضمن مصفوفة items).
     */
    public function withFieldPrefix(string $prefix): static
    {
        $errors = $this->errors() === null ? null : collect($this->errors())
            ->mapWithKeys(fn ($messages, $field) => ["{$prefix}.{$field}" => $messages])
            ->all();

        return new static($this->getMessage(), $this->errorCode, $this->status, $errors);
    }
}
