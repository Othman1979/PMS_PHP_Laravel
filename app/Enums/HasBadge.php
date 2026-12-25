<?php

namespace App\Enums;

use Illuminate\Support\HtmlString;

trait HasBadge
{
    /** Long tables draw hundreds of these; a Blade component would cost about ten times as much for each. */
    public function toBadge(string $class = ''): HtmlString
    {
        $style = $this->badgeStyle();

        return new HtmlString('<span class="'.e(trim('badge '.$this->badge().' '.$class)).'"'.($style === '' ? '' : ' style="'.e($style).'"').'>'.e($this->label()).'</span>');
    }

    public function badgeStyle(): string
    {
        return '';
    }
}
