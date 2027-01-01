<?php

namespace App\Reports;

final readonly class Column
{
    private function __construct(
        public string $key,
        public string $label,
        public string $type,
        public bool $total = false,
        public bool $groupable = false,
        public bool $visible = true,
        public ?string $urlKey = null,
        public ?string $colorKey = null,
        public ?int $width = null,
    ) {}

    public static function text(string $key, string $label, bool $groupable = false, bool $visible = true, ?int $width = null): self
    {
        return new self($key, $label, 'text', groupable: $groupable, visible: $visible, width: $width);
    }

    public static function link(string $key, string $label, string $urlKey): self
    {
        return new self($key, $label, 'link', urlKey: $urlKey);
    }

    public static function badge(string $key, string $label, string $colorKey, bool $groupable = true): self
    {
        return new self($key, $label, 'badge', groupable: $groupable, colorKey: $colorKey);
    }

    public static function int(string $key, string $label, bool $total = false): self
    {
        return new self($key, $label, 'int', total: $total);
    }

    public static function money(string $key, string $label, bool $total = true, bool $visible = true): self
    {
        return new self($key, $label, 'money', total: $total, visible: $visible);
    }

    public static function percent(string $key, string $label): self
    {
        return new self($key, $label, 'percent');
    }

    public static function hours(string $key, string $label): self
    {
        return new self($key, $label, 'hours');
    }

    public static function date(string $key, string $label): self
    {
        return new self($key, $label, 'date');
    }

    public function isNumeric(): bool
    {
        return in_array($this->type, ['int', 'money', 'percent', 'hours'], true);
    }

    public function format(mixed $value): string
    {
        if ($value === null || $value === '') {
            return $this->isNumeric() ? '' : '-';
        }

        return match ($this->type) {
            'money' => number_format((float) $value, 2),
            'percent' => number_format((float) $value, 1).'%',
            'hours' => number_format((float) $value, 1),
            'int' => number_format((int) $value),
            default => (string) $value,
        };
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return array_filter([
            'key' => $this->key,
            'label' => $this->label,
            'type' => $this->type,
            'total' => $this->total,
            'groupable' => $this->groupable,
            'visible' => $this->visible,
            'urlKey' => $this->urlKey,
            'colorKey' => $this->colorKey,
            'width' => $this->width,
        ], fn (mixed $value) => $value !== null);
    }
}
