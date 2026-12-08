<?php
declare(strict_types=1);

/*
 * Development tool (not used at runtime): builds the two demo podcast
 * episodes in demo-assets/podcast/. Each is a short synthesised tone
 * sequence with silence between the notes (no speech, nothing downloaded),
 * encoded to AAC by macOS afconvert:  php demo-assets/make-podcast-demo.php
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
$out = __DIR__ . '/podcast';
$tmp = sys_get_temp_dir() . '/gather-podcast-' . bin2hex(random_bytes(3));
mkdir($tmp);
$rate = 22050;

/** Notes of $len seconds each, a soft sine with fade in and out, separated by silence. */
function chimes(array $freqs, float $len, float $gap, int $rate): string
{
    $data = '';
    foreach ($freqs as $f) {
        $n = (int) ($len * $rate);
        for ($i = 0; $i < $n; $i++) {
            $env = min(1.0, $i / ($rate * 0.05), ($n - $i) / ($rate * 0.6));
            $s = 0.22 * $env * sin(2 * M_PI * $f * $i / $rate);
            $data .= pack('v', (int) round($s * 32767) & 0xffff);
        }
        $data .= str_repeat("\0\0", (int) ($gap * $rate));
    }
    return $data;
}

foreach (['ep1-tide-tables' => [392.0, 440.0, 523.25, 440.0, 392.0, 329.63], 'ep2-night-shift' => [329.63, 392.0, 293.66, 329.63, 261.63, 293.66]] as $name => $notes) {
    $data = chimes(array_merge($notes, $notes), 1.2, 0.8, $rate);
    file_put_contents("$tmp/$name.wav", 'RIFF' . pack('V', 36 + strlen($data)) . 'WAVEfmt ' . pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16) . 'data' . pack('V', strlen($data)) . $data);
    passthru(sprintf('afconvert -f m4af -d aac -b 32000 %s %s', escapeshellarg("$tmp/$name.wav"), escapeshellarg("$out/$name.m4a")));
    unlink("$tmp/$name.wav");
}
rmdir($tmp);
echo "done\n";
