<?php

namespace App\Services\Equipment;

use chillerlan\QRCode\Common\EccLevel;
use chillerlan\QRCode\QRCode;
use chillerlan\QRCode\QROptions;
use Illuminate\Support\Facades\Cache;

class QrCodeService
{
    public function quickRequestUrl(string $code): string
    {
        $base = config('cmms.public_url') ?: request()->getSchemeAndHttpHost();

        return rtrim((string) $base, '/').'/r/'.str_replace('%2F', '/', rawurlencode($code));
    }

    public function svg(string $data): string
    {
        return Cache::rememberForever('qr.'.sha1($data), fn () => $this->draw($data));
    }

    private function draw(string $data): string
    {
        $rows = (new QRCode(new QROptions(['eccLevel' => EccLevel::Q, 'addQuietzone' => true])))
            ->addByteSegment($data)
            ->getQRMatrix()
            ->getBooleanMatrix();
        $size = count($rows);
        $path = '';

        foreach ($rows as $y => $row) {
            for ($x = 0; $x < $size; $x += $run) {
                $run = 1;
                while ($x + $run < $size && $row[$x + $run] === $row[$x]) {
                    $run++;
                }
                $path .= $row[$x] ? "M{$x} {$y}h{$run}v1h-{$run}z" : '';
            }
        }

        return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 '.$size.' '.$size.'" shape-rendering="crispEdges">'
            .'<path fill="#fff" d="M0 0h'.$size.'v'.$size.'H0z"/><path d="'.$path.'"/></svg>';
    }
}
