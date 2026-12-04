<?php

namespace App\Services;

use InvalidArgumentException;

/**
 * Generador nativo de códigos QR en formato SVG conforme a ISO/IEC 18004
 * (Modo Byte, nivel de corrección de errores M - 15%, Versiones 1 a 10).
 * Opera 100% en local sin requerir ext-gd ni servicios externos.
 */
class QrCodeService
{
    /**
     * Tabla de capacidades y estructura de bloques Reed-Solomon para Nivel M (Versiones 1..10).
     * Formato: version => [totalDataCodewords, ecCodewordsPerBlock, [[numBlocks, dataPerBlock], ...]]
     */
    private const VERSION_TABLE_M = [
        1  => [16,  10, [[1, 16]]],
        2  => [28,  16, [[1, 28]]],
        3  => [44,  26, [[1, 44]]],
        4  => [64,  18, [[2, 32]]],
        5  => [86,  24, [[2, 43]]],
        6  => [108, 16, [[4, 27]]],
        7  => [124, 18, [[4, 31]]],
        8  => [154, 22, [[2, 38], [2, 39]]],
        9  => [182, 22, [[3, 36], [2, 37]]],
        10 => [216, 26, [[4, 43], [1, 44]]],
    ];

    /**
     * Coordenadas de patrones de alineación por versión (1..10).
     */
    private const ALIGNMENT_PATTERNS = [
        1  => [],
        2  => [6, 18],
        3  => [6, 22],
        4  => [6, 26],
        5  => [6, 30],
        6  => [6, 34],
        7  => [6, 22, 38],
        8  => [6, 24, 42],
        9  => [6, 26, 46],
        10 => [6, 28, 50],
    ];

    /**
     * Bits de información de formato precalculados (BCH + máscara XOR 0x5412) para Nivel M (00), máscaras 0..7.
     */
    private const FORMAT_INFO_M = [
        0 => 0x5412,
        1 => 0x5125,
        2 => 0x5E7C,
        3 => 0x5B4B,
        4 => 0x45F9,
        5 => 0x40CE,
        6 => 0x4F97,
        7 => 0x4AA0,
    ];

    /**
     * Bits de información de versión (18 bits BCH) para versiones >= 7.
     */
    private const VERSION_INFO = [
        7  => 0x07C94,
        8  => 0x085BC,
        9  => 0x09A99,
        10 => 0x0A4D3,
    ];

    private array $gfExp = [];
    private array $gfLog = [];

    public function __construct()
    {
        $this->initGaloisField();
    }

    /**
     * Genera un código QR en SVG limpio y escalable.
     */
    public function generarSvg(string $texto, int $sizePx = 160, int $marginModules = 2): string
    {
        $matrix = $this->generarMatriz($texto);
        $dimension = count($matrix);
        $totalModules = $dimension + ($marginModules * 2);

        $paths = [];
        for ($r = 0; $r < $dimension; $r++) {
            $c = 0;
            while ($c < $dimension) {
                if ($matrix[$r][$c] === 1) {
                    $run = 1;
                    while (($c + $run) < $dimension && $matrix[$r][$c + $run] === 1) {
                        $run++;
                    }
                    $x = $c + $marginModules;
                    $y = $r + $marginModules;
                    $paths[] = "M{$x} {$y}h{$run}v1h-{$run}z";
                    $c += $run;
                } else {
                    $c++;
                }
            }
        }

        $pathData = implode('', $paths);

        return sprintf(
            '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 %1$d %1$d" width="%2$d" height="%2$d" shape-rendering="crispEdges" role="img" aria-label="Código QR"><rect width="100%%" height="100%%" fill="#ffffff"/><path d="%3$s" fill="#000000"/></svg>',
            $totalModules,
            $sizePx,
            $pathData
        );
    }

    /**
     * Genera una representación vectorial en tabla HTML pura para exportación PDF con DomPDF
     * sin depender de la extensión ext-gd ni librerías externas.
     */
    public function generarTablaHtmlPdf(string $texto, int $modulePx = 3): string
    {
        $matrix = $this->generarMatriz($texto);
        $dim = count($matrix);

        $html = '<table cellspacing="0" cellpadding="0" style="border-collapse:collapse;margin:0 auto;border:4px solid #ffffff;background:#ffffff;">';
        for ($r = 0; $r < $dim; $r++) {
            $html .= '<tr>';
            for ($c = 0; $c < $dim; $c++) {
                $bg = $matrix[$r][$c] === 1 ? '#000000' : '#ffffff';
                $html .= sprintf('<td style="width:%1$dpx;height:%1$dpx;background-color:%2$s;padding:0;margin:0;line-height:0;font-size:0;"></td>', $modulePx, $bg);
            }
            $html .= '</tr>';
        }
        $html .= '</table>';

        return $html;
    }

    /**
     * Genera un Data URI base64 en SVG compatible con DomPDF e impresión HTML.
     */
    public function generarDataUri(string $texto, int $sizePx = 160, int $marginModules = 2): string
    {
        $svg = $this->generarSvg($texto, $sizePx, $marginModules);

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * Construye la matriz binaria (0/1) del código QR seleccionando versión y máscara óptima.
     *
     * @return array<int, array<int, int>>
     */
    public function generarMatriz(string $texto): array
    {
        $bytes = array_values(unpack('C*', $texto));
        $len = count($bytes);

        $version = $this->seleccionarVersion($len);
        [$totalDataCw, $ecCwPerBlock, $blockGroups] = self::VERSION_TABLE_M[$version];

        $dataCodewords = $this->codificarDatosByte($bytes, $version, $totalDataCw);
        $finalBitStream = $this->entrelazarConCorreccionErrores($dataCodewords, $ecCwPerBlock, $blockGroups);

        $size = 17 + ($version * 4);
        [$baseGrid, $isFunction] = $this->inicializarPatronesFuncion($version, $size);
        $this->colocarBitsDatos($baseGrid, $isFunction, $finalBitStream, $size);

        // Evaluar las 8 máscaras estándar y elegir la de menor penalización ISO
        $mejorMascara = 0;
        $menorPenalizacion = PHP_INT_MAX;
        $mejorMatriz = null;

        for ($mask = 0; $mask < 8; $mask++) {
            $candidata = $this->aplicarMascaraYFormato($baseGrid, $isFunction, $mask, $size);
            $penalizacion = $this->calcularPenalizacion($candidata, $size);
            if ($penalizacion < $menorPenalizacion) {
                $menorPenalizacion = $penalizacion;
                $mejorMascara = $mask;
                $mejorMatriz = $candidata;
            }
        }

        return $mejorMatriz ?? $this->aplicarMascaraYFormato($baseGrid, $isFunction, $mejorMascara, $size);
    }

    private function seleccionarVersion(int $byteLen): int
    {
        foreach (self::VERSION_TABLE_M as $ver => [$totalDataCw]) {
            $charCountBits = $ver <= 9 ? 8 : 16;
            $maxBytes = (int) floor((($totalDataCw * 8) - 4 - $charCountBits) / 8);
            if ($byteLen <= $maxBytes) {
                return $ver;
            }
        }

        throw new InvalidArgumentException("El contenido del QR ({$byteLen} bytes) excede la capacidad configurada (máx. 213 bytes).");
    }

    private function codificarDatosByte(array $bytes, int $version, int $totalDataCw): array
    {
        $bits = [];
        // Indicador modo Byte: 0100
        $this->appendBits($bits, 0b0100, 4);
        // Conteo de caracteres: 8 bits para versiones 1..9, 16 bits para versión 10+
        $this->appendBits($bits, count($bytes), $version <= 9 ? 8 : 16);

        foreach ($bytes as $b) {
            $this->appendBits($bits, $b, 8);
        }

        $capacityBits = $totalDataCw * 8;
        $terminator = min(4, $capacityBits - count($bits));
        $this->appendBits($bits, 0, $terminator);

        while (count($bits) % 8 !== 0) {
            $bits[] = 0;
        }

        $codewords = [];
        for ($i = 0, $n = count($bits); $i < $n; $i += 8) {
            $val = 0;
            for ($j = 0; $j < 8; $j++) {
                $val = ($val << 1) | $bits[$i + $j];
            }
            $codewords[] = $val;
        }

        $padBytes = [0xEC, 0x11];
        $padIdx = 0;
        while (count($codewords) < $totalDataCw) {
            $codewords[] = $padBytes[$padIdx % 2];
            $padIdx++;
        }

        return $codewords;
    }

    private function entrelazarConCorreccionErrores(array $dataCodewords, int $ecCwPerBlock, array $blockGroups): array
    {
        $dataBlocks = [];
        $ecBlocks = [];
        $offset = 0;
        $maxDataLen = 0;

        $generator = $this->polinomioGeneradorRS($ecCwPerBlock);

        foreach ($blockGroups as [$numBlocks, $dataPerBlock]) {
            for ($b = 0; $b < $numBlocks; $b++) {
                $block = array_slice($dataCodewords, $offset, $dataPerBlock);
                $offset += $dataPerBlock;
                $dataBlocks[] = $block;
                $ecBlocks[] = $this->calcularRestoRS($block, $generator, $ecCwPerBlock);
                if ($dataPerBlock > $maxDataLen) {
                    $maxDataLen = $dataPerBlock;
                }
            }
        }

        $interleaved = [];
        for ($i = 0; $i < $maxDataLen; $i++) {
            foreach ($dataBlocks as $block) {
                if (isset($block[$i])) {
                    $interleaved[] = $block[$i];
                }
            }
        }

        for ($i = 0; $i < $ecCwPerBlock; $i++) {
            foreach ($ecBlocks as $ec) {
                $interleaved[] = $ec[$i];
            }
        }

        $bits = [];
        foreach ($interleaved as $cw) {
            $this->appendBits($bits, $cw, 8);
        }

        return $bits;
    }

    private function inicializarPatronesFuncion(int $version, int $size): array
    {
        $grid = array_fill(0, $size, array_fill(0, $size, 0));
        $isFunc = array_fill(0, $size, array_fill(0, $size, false));

        // 1. Patrones de búsqueda (3 esquinas) + separadores blancos
        $this->dibujarFinder($grid, $isFunc, 0, 0, $size);
        $this->dibujarFinder($grid, $isFunc, 0, $size - 7, $size);
        $this->dibujarFinder($grid, $isFunc, $size - 7, 0, $size);

        // 2. Patrones de sincronización (Timing patterns fila 6 y columna 6)
        for ($i = 8; $i < $size - 8; $i++) {
            $bit = ($i % 2 === 0) ? 1 : 0;
            if (!$isFunc[6][$i]) {
                $grid[6][$i] = $bit;
                $isFunc[6][$i] = true;
            }
            if (!$isFunc[$i][6]) {
                $grid[$i][6] = $bit;
                $isFunc[$i][6] = true;
            }
        }

        // 3. Patrones de alineación
        $coords = self::ALIGNMENT_PATTERNS[$version];
        $numCoords = count($coords);
        for ($i = 0; $i < $numCoords; $i++) {
            for ($j = 0; $j < $numCoords; $j++) {
                // Omitir las 3 esquinas que coinciden con los Finder patterns
                if (($i === 0 && $j === 0) || ($i === 0 && $j === $numCoords - 1) || ($i === $numCoords - 1 && $j === 0)) {
                    continue;
                }
                $this->dibujarAlignment($grid, $isFunc, $coords[$i], $coords[$j]);
            }
        }

        // 4. Módulo oscuro fijo (4 * V + 9, 8)
        $grid[(4 * $version) + 9][8] = 1;
        $isFunc[(4 * $version) + 9][8] = true;

        // 5. Reservar áreas de información de formato
        for ($i = 0; $i < 9; $i++) {
            if ($i !== 6) {
                $isFunc[8][$i] = true;
                $isFunc[$i][8] = true;
            }
        }
        for ($i = 0; $i < 8; $i++) {
            $isFunc[8][$size - 1 - $i] = true;
            $isFunc[$size - 1 - $i][8] = true;
        }

        // 6. Información de versión para versiones >= 7
        if ($version >= 7 && isset(self::VERSION_INFO[$version])) {
            $vInfo = self::VERSION_INFO[$version];
            for ($i = 0; $i < 18; $i++) {
                $bit = ($vInfo >> $i) & 1;
                $a = intdiv($i, 3);
                $b = ($i % 3) + ($size - 11);

                $grid[$a][$b] = $bit;
                $isFunc[$a][$b] = true;

                $grid[$b][$a] = $bit;
                $isFunc[$b][$a] = true;
            }
        }

        return [$grid, $isFunc];
    }

    private function dibujarFinder(array &$grid, array &$isFunc, int $top, int $left, int $size): void
    {
        for ($dr = -1; $dr <= 7; $dr++) {
            for ($dc = -1; $dc <= 7; $dc++) {
                $r = $top + $dr;
                $c = $left + $dc;
                if ($r < 0 || $r >= $size || $c < 0 || $c >= $size) {
                    continue;
                }

                $inOuter = ($dr >= 0 && $dr <= 6 && $dc >= 0 && $dc <= 6);
                $isBorder = ($dr === 0 || $dr === 6 || $dc === 0 || $dc === 6);
                $isCenter = ($dr >= 2 && $dr <= 4 && $dc >= 2 && $dc <= 4);

                $grid[$r][$c] = ($inOuter && ($isBorder || $isCenter)) ? 1 : 0;
                $isFunc[$r][$c] = true;
            }
        }
    }

    private function dibujarAlignment(array &$grid, array &$isFunc, int $centerR, int $centerC): void
    {
        for ($dr = -2; $dr <= 2; $dr++) {
            for ($dc = -2; $dc <= 2; $dc++) {
                $r = $centerR + $dr;
                $c = $centerC + $dc;
                $dist = max(abs($dr), abs($dc));
                $grid[$r][$c] = ($dist !== 1) ? 1 : 0;
                $isFunc[$r][$c] = true;
            }
        }
    }

    private function colocarBitsDatos(array &$grid, array $isFunc, array $bits, int $size): void
    {
        $bitIdx = 0;
        $totalBits = count($bits);
        $upward = true;

        for ($right = $size - 1; $right >= 1; $right -= 2) {
            if ($right === 6) {
                $right = 5; // Saltar columna vertical de timing
            }

            for ($vert = 0; $vert < $size; $vert++) {
                $r = $upward ? ($size - 1 - $vert) : $vert;
                for ($j = 0; $j < 2; $j++) {
                    $c = $right - $j;
                    if (!$isFunc[$r][$c]) {
                        $grid[$r][$c] = ($bitIdx < $totalBits) ? $bits[$bitIdx] : 0;
                        $bitIdx++;
                    }
                }
            }

            $upward = !$upward;
        }
    }

    private function aplicarMascaraYFormato(array $baseGrid, array $isFunc, int $mask, int $size): array
    {
        $grid = $baseGrid;

        for ($r = 0; $r < $size; $r++) {
            for ($c = 0; $c < $size; $c++) {
                if ($isFunc[$r][$c]) {
                    continue;
                }
                $invert = match ($mask) {
                    0 => (($r + $c) % 2) === 0,
                    1 => ($r % 2) === 0,
                    2 => ($c % 3) === 0,
                    3 => (($r + $c) % 3) === 0,
                    4 => ((intdiv($r, 2) + intdiv($c, 3)) % 2) === 0,
                    5 => ((($r * $c) % 2) + (($r * $c) % 3)) === 0,
                    6 => (((($r * $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    7 => (((($r + $c) % 2) + (($r * $c) % 3)) % 2) === 0,
                    default => false,
                };
                if ($invert) {
                    $grid[$r][$c] ^= 1;
                }
            }
        }

        $formatBits = self::FORMAT_INFO_M[$mask];

        // Copia 1: alrededor del finder superior izquierdo (bit 0 = LSB, bit 14 = MSB)
        for ($i = 0; $i <= 5; $i++) {
            $grid[8][$i] = ($formatBits >> (14 - $i)) & 1;
        }
        $grid[8][7] = ($formatBits >> 8) & 1;
        $grid[8][8] = ($formatBits >> 7) & 1;
        $grid[7][8] = ($formatBits >> 6) & 1;
        for ($i = 9; $i < 15; $i++) {
            $grid[14 - $i][8] = ($formatBits >> (14 - $i)) & 1;
        }

        // Copia 2: esquina inferior izquierda + esquina superior derecha
        for ($i = 0; $i < 7; $i++) {
            $grid[$size - 1 - $i][8] = ($formatBits >> (14 - $i)) & 1;
        }
        for ($i = 7; $i < 15; $i++) {
            $grid[8][$size - 15 + $i] = ($formatBits >> (14 - $i)) & 1;
        }

        return $grid;
    }

    private function calcularPenalizacion(array $grid, int $size): int
    {
        $penalty = 0;

        // Regla 1: módulos consecutivos del mismo color en fila o columna (>= 5)
        for ($i = 0; $i < $size; $i++) {
            $runRow = 1;
            $runCol = 1;
            for ($j = 1; $j < $size; $j++) {
                if ($grid[$i][$j] === $grid[$i][$j - 1]) {
                    $runRow++;
                    if ($runRow === 5) {
                        $penalty += 3;
                    } elseif ($runRow > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runRow = 1;
                }

                if ($grid[$j][$i] === $grid[$j - 1][$i]) {
                    $runCol++;
                    if ($runCol === 5) {
                        $penalty += 3;
                    } elseif ($runCol > 5) {
                        $penalty += 1;
                    }
                } else {
                    $runCol = 1;
                }
            }
        }

        // Regla 2: bloques homogéneos 2x2
        for ($r = 0; $r < $size - 1; $r++) {
            for ($c = 0; $c < $size - 1; $c++) {
                $v = $grid[$r][$c];
                if ($v === $grid[$r][$c + 1] && $v === $grid[$r + 1][$c] && $v === $grid[$r + 1][$c + 1]) {
                    $penalty += 3;
                }
            }
        }

        return $penalty;
    }

    private function appendBits(array &$bits, int $val, int $len): void
    {
        for ($i = $len - 1; $i >= 0; $i--) {
            $bits[] = ($val >> $i) & 1;
        }
    }

    private function initGaloisField(): void
    {
        $x = 1;
        for ($i = 0; $i < 255; $i++) {
            $this->gfExp[$i] = $x;
            $this->gfLog[$x] = $i;
            $x <<= 1;
            if ($x & 0x100) {
                $x ^= 0x11D;
            }
        }
        for ($i = 255; $i < 512; $i++) {
            $this->gfExp[$i] = $this->gfExp[$i - 255];
        }
    }

    private function gfMul(int $a, int $b): int
    {
        if ($a === 0 || $b === 0) {
            return 0;
        }

        return $this->gfExp[$this->gfLog[$a] + $this->gfLog[$b]];
    }

    private function polinomioGeneradorRS(int $degree): array
    {
        $poly = [1];
        for ($i = 0; $i < $degree; $i++) {
            $next = array_fill(0, count($poly) + 1, 0);
            $root = $this->gfExp[$i];
            foreach ($poly as $idx => $coef) {
                $next[$idx] ^= $coef;
                $next[$idx + 1] ^= $this->gfMul($coef, $root);
            }
            $poly = $next;
        }

        // Retornar coeficientes sin el término líder x^degree
        return array_slice($poly, 1);
    }

    private function calcularRestoRS(array $data, array $generator, int $degree): array
    {
        $rem = array_fill(0, $degree, 0);
        foreach ($data as $byte) {
            $factor = $byte ^ array_shift($rem);
            $rem[] = 0;
            if ($factor !== 0) {
                for ($i = 0; $i < $degree; $i++) {
                    $rem[$i] ^= $this->gfMul($generator[$i], $factor);
                }
            }
        }

        return $rem;
    }
}
