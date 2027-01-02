<?php
declare(strict_types=1);

use Core\UploadException;

const MEDIA_VARIANT_WIDTHS = [400, 800, 1600];
const MEDIA_MAX_PIXELS = 40_000_000;

/** Sniffed MIME type => [kind, allowed extensions, stored extension]. */
function media_types(): array
{
    return [
        'image/jpeg' => ['image', ['jpg', 'jpeg'], 'jpg'],
        'image/png'  => ['image', ['png'], 'png'],
        'image/webp' => ['image', ['webp'], 'webp'],
        'image/gif'  => ['image', ['gif'], 'png'],
        'application/pdf' => ['document', ['pdf'], 'pdf'],
        'application/msword' => ['document', ['doc'], 'doc'],
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => ['document', ['docx'], 'docx'],
        'application/vnd.ms-excel' => ['document', ['xls'], 'xls'],
        'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet' => ['document', ['xlsx'], 'xlsx'],
        'application/vnd.ms-powerpoint' => ['document', ['ppt'], 'ppt'],
        'application/vnd.openxmlformats-officedocument.presentationml.presentation' => ['document', ['pptx'], 'pptx'],
        'audio/mpeg' => ['audio', ['mp3'], 'mp3'],
        'audio/mp4'  => ['audio', ['m4a'], 'm4a'],
        'audio/x-m4a' => ['audio', ['m4a'], 'm4a'],
        'audio/ogg'  => ['audio', ['ogg', 'oga'], 'ogg'],
        'video/mp4'  => ['video', ['mp4', 'm4v'], 'mp4'],
        'video/webm' => ['video', ['webm'], 'webm'],
    ];
}

/** Size limit per kind, in bytes. */
function media_size_limit(string $kind): int
{
    return match ($kind) {
        'image' => 10 * 1024 * 1024,
        'document' => 20 * 1024 * 1024,
        'audio' => 100 * 1024 * 1024,
        'video' => 300 * 1024 * 1024,
        default => 0,
    };
}

/** Human list of accepted extensions (for help text and the accept attribute). */
function media_accept(?string $kind = null): string
{
    $exts = [];
    foreach (media_types() as [$k, $allowed]) {
        if ($kind === null || $k === $kind) {
            foreach ($allowed as $x) {
                $exts['.' . $x] = true;
            }
        }
    }
    return implode(',', array_keys($exts));
}

/**
 * Validate a file by its real content: sniffed MIME, extension allow-list
 * matching that MIME, and per-kind size limit.
 * @return array{kind:string, mime:string, ext:string}
 */
function media_validate(string $path, string $originalName, int $size, ?string $onlyKind = null): array
{
    if (!is_file($path) || $size <= 0) {
        throw new UploadException('The file is empty or missing.');
    }
    $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($path);

    // Office Open XML files are zips; confirm the package marker and trust the extension.
    if (in_array($mime, ['application/zip', 'application/octet-stream'], true) && in_array($ext, ['docx', 'xlsx', 'pptx'], true)) {
        $zip = new ZipArchive();
        if ($zip->open($path) === true && $zip->locateName('[Content_Types].xml') !== false) {
            $mime = [
                'docx' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
                'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'pptx' => 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
            ][$ext];
        }
        $zip->close();
    }
    // An .m4a audio file is often sniffed as video/mp4.
    if ($mime === 'video/mp4' && $ext === 'm4a') {
        $mime = 'audio/mp4';
    }

    $types = media_types();
    if (!isset($types[$mime])) {
        throw new UploadException('This type of file is not allowed.');
    }
    [$kind, $allowedExt, $storeExt] = $types[$mime];
    if (!in_array($ext, $allowedExt, true)) {
        throw new UploadException('The file extension does not match its content.');
    }
    if ($onlyKind !== null && $kind !== $onlyKind) {
        throw new UploadException('Please choose ' . ($onlyKind === 'image' ? 'an image' : 'a ' . $onlyKind) . ' file.');
    }
    if ($size > media_size_limit($kind)) {
        throw new UploadException(sprintf('The file is too large (limit %d MB).', media_size_limit($kind) / 1048576));
    }
    if ($kind === 'image') {
        $info = getimagesize($path);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            throw new UploadException('The image could not be read.');
        }
        if ($info[0] * $info[1] > MEDIA_MAX_PIXELS) {
            throw new UploadException('The image is too large (over 40 megapixels).');
        }
    }
    return ['kind' => $kind, 'mime' => $mime, 'ext' => $storeExt];
}

/** Normalise one entry of $_FILES (single upload) or throw. */
function media_upload_from_files(array $f): array
{
    $err = $f['error'] ?? UPLOAD_ERR_NO_FILE;
    if (is_array($err)) {
        throw new UploadException('Unexpected multiple upload.');
    }
    if ($err === UPLOAD_ERR_INI_SIZE || $err === UPLOAD_ERR_FORM_SIZE) {
        throw new UploadException('The file is too large for the server.');
    }
    if ($err !== UPLOAD_ERR_OK || !is_uploaded_file((string) ($f['tmp_name'] ?? ''))) {
        throw new UploadException('The upload failed. Please try again.');
    }
    return ['tmp' => (string) $f['tmp_name'], 'name' => (string) $f['name'], 'size' => (int) $f['size']];
}

/** Turn a multiple-file input ($_FILES['x'] with arrays) into a list of single entries. */
function media_files_list(array $f): array
{
    if (!is_array($f['name'] ?? null)) {
        return ($f['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE ? [] : [$f];
    }
    $out = [];
    foreach (array_keys($f['name']) as $i) {
        if (($f['error'][$i] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
            continue;
        }
        $out[] = ['name' => $f['name'][$i], 'type' => $f['type'][$i] ?? '', 'tmp_name' => $f['tmp_name'][$i], 'error' => $f['error'][$i], 'size' => $f['size'][$i]];
    }
    return $out;
}

/**
 * Store a validated file and create its media row.
 * $isUpload: true for PHP uploads (move_uploaded_file), false for local files (seeding, tests).
 * @param array{visibility?:string, folder?:string, alt?:string, title?:string, kind?:string, focal_x?:int, focal_y?:int} $opts
 */
function media_store(string $tmp, string $originalName, int $size, ?int $userId, bool $isUpload = true, array $opts = []): int
{
    $info = media_validate($tmp, $originalName, $size, $opts['kind'] ?? null);
    $visibility = in_array($opts['visibility'] ?? 'public', ['public', 'members', 'private'], true) ? ($opts['visibility'] ?? 'public') : 'public';
    $stored = media_write_files($tmp, $info, $isUpload, $visibility);
    $title = $opts['title'] ?? pathinfo($originalName, PATHINFO_FILENAME);
    return db_insert('media', [
        'kind' => $info['kind'],
        'path' => $stored['path'],
        'original_name' => mb_substr(basename($originalName), 0, 255),
        'mime' => $info['kind'] === 'image' ? $stored['mime'] : $info['mime'],
        'size' => $stored['size'],
        'width' => $stored['width'],
        'height' => $stored['height'],
        'title' => mb_substr((string) $title, 0, 200),
        'alt' => mb_substr((string) ($opts['alt'] ?? ''), 0, 300),
        'folder' => mb_substr(slugify((string) ($opts['folder'] ?? ''), 80), 0, 80),
        'visibility' => $visibility,
        'variants' => $stored['variants'] ? json_encode($stored['variants'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null,
        'uploaded_by' => $userId,
    ] + (isset($opts['focal_x'], $opts['focal_y']) ? ['focal_x' => max(0, min(100, (int) $opts['focal_x'])), 'focal_y' => max(0, min(100, (int) $opts['focal_y']))] : []));
}

/**
 * Write the original (re-encoded for images) and variants.
 * @return array{path:string, mime:string, size:int, width:?int, height:?int, variants:array<int,string>}
 */
function media_write_files(string $tmp, array $info, bool $isUpload, string $visibility): array
{
    $sub = gmdate('Y') . '/' . gmdate('m');
    $name = bin2hex(random_bytes(16));
    $origDir = BASE . '/storage/originals/' . $sub;
    if (!is_dir($origDir) && !mkdir($origDir, 0775, true) && !is_dir($origDir)) {
        throw new RuntimeException('Cannot create media folder');
    }
    $rel = $sub . '/' . $name . '.' . $info['ext'];
    $dest = BASE . '/storage/originals/' . $rel;

    if ($info['kind'] !== 'image') {
        $ok = $isUpload ? move_uploaded_file($tmp, $dest) : copy($tmp, $dest);
        if (!$ok) {
            throw new RuntimeException('Could not save the file');
        }
        return ['path' => $rel, 'mime' => $info['mime'], 'size' => (int) filesize($dest), 'width' => null, 'height' => null, 'variants' => []];
    }

    // Images are decoded and re-encoded: this strips EXIF/GPS and any payload hidden in the file.
    $img = image_load($tmp, $info['mime']);
    $storeMime = ['jpg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'][$info['ext']];
    image_save($img, $dest, $storeMime, 90);
    if ($isUpload && is_file($tmp)) {
        unlink($tmp);
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $public = $visibility === 'public';
    $variantDir = $public ? BASE . '/public/uploads/' . $sub : BASE . '/storage/variants/' . $sub;
    if (!is_dir($variantDir) && !mkdir($variantDir, 0775, true) && !is_dir($variantDir)) {
        throw new RuntimeException('Cannot create variant folder');
    }
    $variants = [];
    foreach (media_variant_widths($w) as $vw) {
        $vh = max(1, (int) round($h * $vw / $w));
        $resized = image_resize($img, $vw, $vh);
        $file = $name . '-' . $vw . '.webp';
        image_save($resized, $variantDir . '/' . $file, 'image/webp', 80);
        unset($resized);
        $variants[$vw] = ($public ? 'uploads/' : '') . $sub . '/' . $file;
    }
    unset($img);
    return ['path' => $rel, 'mime' => $storeMime, 'size' => (int) filesize($dest), 'width' => $w, 'height' => $h, 'variants' => $variants];
}

/** Variant widths for an image of width $w: each standard width below it, plus the capped full size. */
function media_variant_widths(int $w): array
{
    $out = array_values(array_filter(MEDIA_VARIANT_WIDTHS, static fn (int $x): bool => $x < $w));
    $out[] = min($w, max(MEDIA_VARIANT_WIDTHS));
    return array_values(array_unique($out));
}

function image_load(string $path, string $mime): GdImage
{
    ini_set('memory_limit', '512M');
    $img = match ($mime) {
        'image/jpeg' => imagecreatefromjpeg($path),
        'image/png' => imagecreatefrompng($path),
        'image/webp' => imagecreatefromwebp($path),
        'image/gif' => imagecreatefromgif($path),
        default => false,
    };
    if (!$img instanceof GdImage) {
        throw new UploadException('The image could not be decoded.');
    }
    if (!imageistruecolor($img)) {
        imagepalettetotruecolor($img);
    }
    imagealphablending($img, false);
    imagesavealpha($img, true);
    if ($mime === 'image/jpeg') {
        $img = image_orient($img, exif_orientation($path));
    }
    return $img;
}

/** EXIF orientation (1 when missing). Broken EXIF blocks are common, so their warnings are ignored here only. */
function exif_orientation(string $path): int
{
    if (!function_exists('exif_read_data')) {
        return 1;
    }
    set_error_handler(static fn (): bool => true, E_WARNING | E_NOTICE);
    try {
        $exif = exif_read_data($path);
    } finally {
        restore_error_handler();
    }
    return is_array($exif) ? (int) ($exif['Orientation'] ?? 1) : 1;
}

function image_orient(GdImage $img, int $orientation): GdImage
{
    $rotated = match ($orientation) {
        3 => imagerotate($img, 180, 0),
        6 => imagerotate($img, -90, 0),
        8 => imagerotate($img, 90, 0),
        default => null,
    };
    if ($rotated instanceof GdImage) {
        unset($img);
        return $rotated;
    }
    if ($orientation === 2) {
        imageflip($img, IMG_FLIP_HORIZONTAL);
    } elseif ($orientation === 4) {
        imageflip($img, IMG_FLIP_VERTICAL);
    }
    return $img;
}

function image_resize(GdImage $src, int $w, int $h): GdImage
{
    $dst = imagecreatetruecolor($w, $h);
    imagealphablending($dst, false);
    imagesavealpha($dst, true);
    imagefill($dst, 0, 0, imagecolorallocatealpha($dst, 0, 0, 0, 127));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, $w, $h, imagesx($src), imagesy($src));
    return $dst;
}

function image_save(GdImage $img, string $dest, string $mime, int $quality): void
{
    $ok = match ($mime) {
        'image/jpeg' => imagejpeg($img, $dest, $quality),
        'image/png' => imagepng($img, $dest, 6),
        'image/webp' => imagewebp($img, $dest, $quality),
        default => false,
    };
    if (!$ok) {
        throw new RuntimeException('Could not write image');
    }
}

/** @return array<string,mixed>|null media row with variants decoded */
function media_find(?int $id): ?array
{
    if ($id === null || $id <= 0) {
        return null;
    }
    $cache = &media_cache();
    if (!array_key_exists($id, $cache)) {
        $cache[$id] = media_decode(q_one('SELECT * FROM media WHERE id = ?', [$id]));
    }
    return $cache[$id];
}

/** Load many media rows in one query (avoids N+1 on list pages). */
function media_preload(array $ids): void
{
    $cache = &media_cache();
    $ids = array_values(array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0 && !array_key_exists($i, $cache))));
    if ($ids === []) {
        return;
    }
    foreach ($ids as $i) {
        $cache[$i] = null;
    }
    foreach (q_all('SELECT * FROM media WHERE id IN (' . db_placeholders(count($ids)) . ')', $ids) as $row) {
        $cache[(int) $row['id']] = media_decode($row);
    }
}

function &media_cache(): array
{
    static $cache = [];
    return $cache;
}

function media_forget(int $id): void
{
    $cache = &media_cache();
    unset($cache[$id]);
}

function media_decode(?array $row): ?array
{
    if ($row === null) {
        return null;
    }
    $v = $row['variants'] ? json_decode((string) $row['variants'], true) : [];
    $row['variants'] = [];
    foreach (is_array($v) ? $v : [] as $w => $p) {
        $row['variants'][(int) $w] = (string) $p;
    }
    ksort($row['variants']);
    return $row;
}

/** URL of the original file (served by PHP with an access check). */
function media_original_url(array $m): string
{
    $name = slugify(pathinfo((string) $m['original_name'], PATHINFO_FILENAME), 60) ?: 'file';
    $ext = strtolower(pathinfo((string) $m['path'], PATHINFO_EXTENSION));
    return '/media/' . (int) $m['id'] . '/' . $name . '.' . $ext;
}

/** URL of the smallest variant at least $width wide (or the largest). */
function media_url(?array $m, int $width = 800): string
{
    if ($m === null) {
        return '';
    }
    if ($m['kind'] !== 'image' || $m['variants'] === []) {
        return media_original_url($m);
    }
    $chosen = array_key_last($m['variants']);
    foreach (array_keys($m['variants']) as $w) {
        if ($w >= $width) {
            $chosen = $w;
            break;
        }
    }
    return media_variant_url($m, $chosen);
}

function media_variant_url(array $m, int $w): string
{
    if ($m['visibility'] === 'public') {
        return '/' . $m['variants'][$w];
    }
    return '/media/' . (int) $m['id'] . '/w/' . $w;
}

/**
 * Classes that move a cropped image's object-position to its focal point
 * (strict CSP: no style attributes, so 5 % steps map to fx-NN / fy-NN classes).
 */
function media_focal_class(?array $m): string
{
    if ($m === null) {
        return '';
    }
    $x = (int) (round(max(0, min(100, (int) ($m['focal_x'] ?? 50))) / 5) * 5);
    $y = (int) (round(max(0, min(100, (int) ($m['focal_y'] ?? 50))) / 5) * 5);
    return $x === 50 && $y === 50 ? '' : 'fx-' . $x . ' fy-' . $y;
}

/** Responsive, lazy <img>. Returns '' when there is no image. */
function img_html(?array $m, string $sizes = '100vw', ?string $alt = null, string $class = '', bool $lazy = true, int $width = 800): string
{
    if ($m === null || $m['kind'] !== 'image' || ($m['visibility'] !== 'public' && !media_can_view($m, current_user()))) {
        return '';
    }
    $srcset = [];
    foreach (array_keys($m['variants']) as $w) {
        $srcset[] = media_variant_url($m, $w) . ' ' . $w . 'w';
    }
    $w = (int) $m['width'];
    $h = (int) $m['height'];
    $dispW = min($width, $w ?: $width);
    $dispH = $w > 0 ? (int) round($h * $dispW / $w) : $dispW;
    $class = trim($class . ' ' . media_focal_class($m));
    return sprintf(
        '<img src="%s" srcset="%s" sizes="%s" width="%d" height="%d" alt="%s"%s%s decoding="async">',
        e(media_url($m, $width)),
        e(implode(', ', $srcset)),
        e($sizes),
        $dispW,
        $dispH,
        e($alt ?? (string) $m['alt']),
        $class !== '' ? ' class="' . e($class) . '"' : '',
        $lazy ? ' loading="lazy"' : ' fetchpriority="high"'
    );
}

/**
 * Folders whose files follow their own access rules (message, receipt and
 * workflow attachments, certificate signatures). The media library never
 * moves a file into or out of them (review of stage 2).
 */
const MEDIA_RESERVED_FOLDERS = ['messages', 'receipts', 'attachments', 'certificates'];

function media_folder_reserved(string $folder): bool
{
    return in_array(slugify($folder, 80), MEDIA_RESERVED_FOLDERS, true);
}

/**
 * Who may open a file. Member photos (private, folder member-photos) are for
 * their owner and staff with the members permission; other private files for
 * their uploader and staff.
 */
function media_can_view(array $m, ?array $user): bool
{
    if ((string) $m['folder'] === 'messages' && $m['visibility'] === 'private') {
        return msg_attachment_can_view((int) $m['id'], $user); // C3: participants only
    }
    if ((string) $m['folder'] === 'receipts' && $m['visibility'] === 'private') {
        return payment_receipt_can_view((int) $m['id'], $user); // D2: the member and payments admins only
    }
    if ((string) $m['folder'] === 'certificates' && $m['visibility'] === 'private') {
        // H4: signature images for certificates: the admins who print them (the members permission; chapter admins too).
        // Review of stage 3: any staff account was enough before.
        return is_staff($user) && user_can($user, 'members');
    }
    if ((string) $m['folder'] === ATTACHMENT_FOLDER) {
        return false; // H2/H3: workflow attachments are served only by /attachments/{token} after the record's check
    }
    return match ($m['visibility']) {
        'public' => true,
        'members' => viewer_is_member($user),
        default => ($user !== null && (int) $m['uploaded_by'] === (int) $user['id'] && $user['status'] === 'active')
            || ((string) $m['folder'] === 'member-photos' ? user_can($user, 'members') && media_member_photo_in_scope((int) $m['id'], $user) : is_staff($user) && !admin_is_scoped($user)),
    };
}

/** G5: a chapter admin sees the photos of their chapters' members only. */
function media_member_photo_in_scope(int $mediaId, array $user): bool
{
    if (admin_scope($user) === null) {
        return true;
    }
    $chapter = q_val('SELECT chapter_id FROM members WHERE photo_media_id = ? LIMIT 1', [$mediaId]);
    return scope_allows_chapter($chapter !== null ? (int) $chapter : null, $user);
}

/** May this file be attached to content, sections or emails? Never member photos or other private files. */
function media_attachable(?array $m): bool
{
    return $m !== null && $m['visibility'] !== 'private' && (string) $m['folder'] !== 'member-photos';
}

/** Media ids under "media_id" / "*_media_id" keys anywhere in builder sections or campaign blocks JSON. */
function media_ids_in_json(?string $json): array
{
    $data = json_decode((string) $json, true);
    $ids = [];
    $walk = static function (mixed $node) use (&$walk, &$ids): void {
        if (!is_array($node)) {
            return;
        }
        foreach ($node as $k => $v) {
            if (is_string($k) && preg_match('/(^|_)media_id$/', $k) && (is_int($v) || (is_string($v) && ctype_digit($v))) && (int) $v > 0) {
                $ids[(int) $v] = true;
            } elseif (is_array($v)) {
                $walk($v);
            }
        }
    };
    $walk($data);
    return array_keys($ids);
}

/**
 * Files a text points to: pictures placed by the name of a public copy (uploads/…/<name>-800.webp), and links by
 * number (/media/12/…). In JSON the slashes may be escaped.
 * @param array<string,int> $names file name (32 hex digits) => media id
 * @return array{0:list<int>, 1:list<int>} placed by name, linked by number
 */
function media_ids_in_text(string $text, array $names): array
{
    preg_match_all('/(?<![0-9a-f])[0-9a-f]{32}(?![0-9a-f])/', $text, $n);
    preg_match_all('~media\\\\?/(\d{1,10})\\\\?/~', $text, $l);
    return [array_values(array_unique(array_values(array_intersect_key($names, array_flip($n[0]))))), array_values(array_unique(array_map('intval', $l[1])))];
}

/** Texts written by people in which a file can be placed or linked: [table, columns, title column, label, admin url]. */
function media_text_places(): array
{
    $out = [];
    foreach (content_types() as $key => $t) {
        $cols = [];
        foreach ($t['fields'] as $f) {
            if (in_array($f['type'], ['richtext', 'textarea', 'text', 'url'], true) && empty($f['virtual'])) {
                $cols[] = $f['name'];
            }
        }
        if ($cols !== []) {
            $out[] = [$t['table'], $cols, $t['title'], $t['label'], '/admin/' . $key . '/%d/edit'];
        }
    }
    return array_merge($out, [
        ['menu_items', ['url'], 'label', 'Menu', '/admin/menus'],
        ['notices', ['body'], 'title', 'Notice', '/admin/notices/%d'],
        ['jobs', ['description', 'apply_url'], 'title', 'Job', '/admin/jobs'],
        ['partner_offers', ['description', 'link'], 'name', 'Partner offer', '/admin/partners/%d'],
        ['radio_media', ['description'], 'title', 'Radio programme', '/admin/radio/media/%d'],
    ]);
}

/** Rows in small batches, so that long texts are not all in memory at once. $sql ends with a WHERE clause; its first column is the id, called rid. */
function media_text_rows(string $sql, string $idCol, array $params): Generator
{
    $last = 0;
    do {
        $rows = q_all("$sql AND $idCol > ? ORDER BY $idCol LIMIT 200", array_merge($params, [$last]));
        foreach ($rows as $r) {
            $last = (int) $r['rid'];
            yield $r;
        }
    } while (count($rows) === 200);
}

/**
 * Every place a media item is used. 'needs' is the visibility that place
 * requires: 'public' (shown to everyone, or the builder/emails need a public
 * file), 'members' (members-only item or card artwork), 'pin' (a picture placed
 * in a text by file name: moving the file would break it, so its visibility
 * is left alone), or 'link' (linked by number, or placed in something visitors
 * do not see: in use, but no reason to make or keep a file public).
 * @return list<array{label:string,title:string,url:string,needs:string,table:string,row:int}>
 */
function media_references(int $id): array
{
    return media_reference_map($id)[$id] ?? [];
}

/**
 * The same for the whole library in one pass, or for one file.
 * @return array<int,list<array{label:string,title:string,url:string,needs:string,table:string,row:int}>> by media id; files that are not used are missing
 */
function media_reference_map(?int $only = null): array
{
    $out = [];
    // table/row name the referencing record (E5: demo removal keeps media the owner's own content uses).
    $add = static function (int $id, string $label, string $title, string $url, string $needs, string $table = '', int $row = 0) use (&$out, $only): void {
        if ($id > 0 && ($only === null || $only === $id)) {
            $out[$id][] = ['label' => $label, 'title' => $title, 'url' => $url, 'needs' => $needs, 'table' => $table, 'row' => $row];
        }
    };
    $vis = static fn (array $r): string => ($r['vis'] ?? 'public') === 'public' ? 'public' : 'members';
    $is = static fn (string $col): string => $only === null ? "$col IS NOT NULL" : "$col = " . $only;
    // [table, column, title column, label, admin url, has a visibility column]
    $refs = [
        ['posts', 'cover_media_id', 'title', 'Post', '/admin/posts/%d/edit', true],
        ['events', 'cover_media_id', 'title', 'Event', '/admin/events/%d/edit', true],
        ['albums', 'cover_media_id', 'title', 'Album cover', '/admin/albums/%d/edit', true],
        ['downloads', 'cover_media_id', 'title', 'Download cover', '/admin/downloads/%d/edit', true],
        ['downloads', 'file_media_id', 'title', 'Download file', '/admin/downloads/%d/edit', true],
        ['pages', 'cover_media_id', 'title', 'Page', '/admin/pages/%d/edit', true],
        ['leaders', 'photo_media_id', 'name', 'Leader', '/admin/leaders/%d/edit', false],
        ['awards', 'photo_media_id', 'recipient', 'Award', '/admin/awards/%d/edit', false],
        ['groups_orgs', 'logo_media_id', 'name', 'Group', '/admin/groups/%d/edit', false],
        ['branches', 'desk_photo_media_id', 'name', 'Coordinator’s photo', '/admin/branches/%d/edit', false],
        ['members', 'photo_media_id', 'first_name', 'Member photo', '/admin', false],
        ['radio_media', 'media_id', 'title', 'Radio programme', '/admin/radio/media/%d', false],
        ['radio_media', 'cover_media_id', 'title', 'Radio cover', '/admin/radio/media/%d', false],
        // E2 and E3 content (public pages, podcast feeds).
        ['services', 'cover_media_id', 'name', 'Service', '/admin/services/%d/edit', false],
        ['testimonials', 'photo_media_id', 'name', 'Testimonial', '/admin/testimonials/%d/edit', false],
        ['portfolio_projects', 'cover_media_id', 'title', 'Portfolio project', '/admin/portfolio/%d/edit', false],
        ['listings', 'logo_media_id', 'name', 'Logo of a business or product', '/admin/listings/%d/edit', false],
        ['listings', 'cover_media_id', 'name', 'Business or product', '/admin/listings/%d/edit', false],
        ['authors', 'photo_media_id', 'name', 'Author', '/admin/authors/%d/edit', false],
        ['series', 'cover_media_id', 'name', 'Series', '/admin/series/%d/edit', false],
        ['issues', 'cover_media_id', 'title', 'Issue cover', '/admin/issues/%d/edit', false],
        ['podcast_shows', 'cover_media_id', 'title', 'Podcast show', '/admin/podcast-shows/%d/edit', false],
        ['podcast_episodes', 'audio_media_id', 'title', 'Podcast episode audio', '/admin/episodes/%d/edit', false],
        ['podcast_episodes', 'cover_media_id', 'title', 'Podcast episode', '/admin/episodes/%d/edit', false],
    ];
    foreach (q_all('SELECT i.media_id AS mid, p.id, p.title FROM portfolio_items i JOIN portfolio_projects p ON p.id = i.project_id WHERE ' . $is('i.media_id') . ' GROUP BY i.media_id, p.id, p.title') as $r) {
        $add((int) $r['mid'], 'Portfolio gallery', (string) $r['title'], '/admin/portfolio/' . $r['id'] . '/gallery', 'public', 'portfolio_projects', (int) $r['id']);
    }
    foreach ($refs as [$table, $col, $titleCol, $label, $url, $hasVis]) {
        $sql = 'SELECT ' . db_ident($col) . ' AS mid, id, ' . db_ident($titleCol) . ' AS t' . ($hasVis ? ', visibility AS vis' : '') . ' FROM ' . db_ident($table) . ' WHERE ' . $is(db_ident($col));
        foreach (q_all($sql) as $r) {
            $add((int) $r['mid'], $label, (string) $r['t'], sprintf($url, $r['id']), $hasVis ? $vis($r) : 'public', $table, (int) $r['id']);
        }
    }
    // H7 (review of stage 5, M3): a partner item's image; public once the item is approved (shown on the group's page).
    foreach (q_all('SELECT image_media_id AS mid, id, name, status FROM partner_offers WHERE ' . $is('image_media_id')) as $r) {
        $add((int) $r['mid'], 'Partner offer', (string) $r['name'], '/admin/partners/' . $r['id'], $r['status'] === 'approved' ? 'public' : 'pin', 'partner_offers', (int) $r['id']);
    }
    foreach (q_all('SELECT p.media_id AS mid, a.id, a.title, a.visibility AS vis FROM album_photos p JOIN albums a ON a.id = p.album_id WHERE ' . $is('p.media_id') . ' GROUP BY p.media_id, a.id, a.title, a.visibility') as $r) {
        $add((int) $r['mid'], 'Album photo', (string) $r['title'], '/admin/albums/' . $r['id'] . '/photos', $vis($r), 'albums', (int) $r['id']);
    }
    foreach (['site.logo_media_id' => 'Site logo', 'site.favicon_media_id' => 'Site icon (favicon)', 'site.share_image_media_id' => 'Sharing picture'] as $key => $label) {
        $add((int) setting($key, 0), $label, 'Settings', '/admin/settings', 'public', 'settings:' . $key);
    }
    foreach (['card.background_media_id' => 'Member card background', 'card.signature_media_id' => 'Member card signature'] as $key => $label) {
        $add((int) setting($key, 0), $label, 'Membership settings', '/admin/settings/membership', 'members', 'settings:' . $key);
    }
    foreach (ARTWORK_DESIGNS as $key => $d) {
        $add(artwork_design($key)['media_id'], 'Artwork: ' . $d['label'], 'Artwork', '/admin/settings/' . ($d['feature'] === 'certificates' ? 'certificates' : 'membership') . '/artwork/' . $key,
            $d['visibility'] === 'members' ? 'members' : 'pin', 'settings:artwork');
    }
    // H4 (review of stage 3): the certificate seal and signature images are in use while Certificate settings name them.
    $cert = setting('certificates');
    foreach (['seal_media_id' => 'Certificate seal', 'sig1_media_id' => 'Certificate signature', 'sig2_media_id' => 'Certificate signature'] as $key => $label) {
        $add(is_array($cert) ? (int) ($cert[$key] ?? 0) : 0, $label, 'Certificate settings', '/admin/settings/certificates', $key === 'seal_media_id' ? 'public' : 'pin', 'settings:certificates');
    }

    // Everything below is found by reading: JSON of the builder and of newsletters, and texts.
    $names = [];
    foreach (q_all('SELECT id, path FROM media' . ($only !== null ? ' WHERE id = ' . $only : '')) as $r) {
        $names[pathinfo((string) $r['path'], PATHINFO_FILENAME)] = (int) $r['id'];
    }
    // Which rows are worth reading. "_/" stands for "\/", as JSON may write it.
    $like = $only === null ? ['%media%', '%uploads%'] : array_merge(["%media/$only/%", "%media_/{$only}_/%"], array_map(static fn (string $n): string => "%$n%", array_map('strval', array_keys($names))));
    $has = static fn (string $expr, bool $json = false): string => '(' . implode(' OR ', array_fill(0, count($like) + ($json && $only !== null ? 1 : 0), "$expr LIKE ?")) . ')';
    $jsonLike = $only === null ? $like : array_merge($like, ["%$only%"]);
    // Builder sections (live pages, revisions, saved templates) and campaign blocks: these need public images.
    $json = [
        ["SELECT id AS rid, id AS page, title, sections AS j, '' AS x FROM pages WHERE " . $has('sections', true), 'id', 'Page section', '/admin/pages/%d/builder', 'pages', 'pin'],
        ["SELECT r.id AS rid, r.page_id AS page, p.title, r.sections AS j, COALESCE(r.body, '') AS x FROM page_revisions r JOIN pages p ON p.id = r.page_id WHERE " . $has("CONCAT_WS(' ', r.sections, r.body)", true), 'r.id', 'Page revision', '/admin/pages/%d/builder', 'pages', 'link'],
        ["SELECT id AS rid, id AS page, name AS title, sections AS j, '' AS x FROM section_templates WHERE " . $has('sections', true), 'id', 'Saved template', '/admin/templates', 'section_templates', 'link'],
        ["SELECT id AS rid, id AS page, subject AS title, blocks AS j, COALESCE(html_snapshot, '') AS x FROM campaigns WHERE " . $has("CONCAT_WS(' ', blocks, html_snapshot)", true), 'id', 'Campaign', '/admin/campaigns/%d', 'campaigns', 'link'],
    ];
    foreach ($json as [$sql, $idCol, $label, $url, $table, $placedNeeds]) {
        foreach (media_text_rows($sql, $idCol, $jsonLike) as $r) {
            $ids = media_ids_in_json($r['j']);
            [$placed, $linked] = media_ids_in_text($r['j'] . ' ' . $r['x'], $names);
            foreach ([['public', $ids], [$placedNeeds, $placed], ['link', array_diff($linked, $ids, $placed)]] as [$needs, $list]) {
                foreach ($list as $id) {
                    $add($id, $label, (string) $r['title'], sprintf($url, $r['page']), $needs, $table, (int) $r['page']);
                }
            }
        }
    }
    foreach (media_text_places() as [$table, $cols, $titleCol, $label, $url]) {
        $text = "CONCAT_WS(' ', " . implode(', ', array_map(db_ident(...), $cols)) . ')';
        foreach (media_text_rows('SELECT id AS rid, ' . db_ident($titleCol) . " AS t, $text AS x FROM " . db_ident($table) . ' WHERE ' . $has($text), 'id', $like) as $r) {
            [$placed, $linked] = media_ids_in_text((string) $r['x'], $names);
            foreach ($placed as $id) {
                $add($id, 'Embedded in', (string) $r['t'], sprintf($url, $r['rid']), 'pin', $table, (int) $r['rid']);
            }
            foreach (array_diff($linked, $placed) as $id) {
                $add($id, 'Linked in', $label . ': ' . $r['t'], sprintf($url, $r['rid']), 'link', $table, (int) $r['rid']);
            }
        }
    }
    // Two places whose rows have a name instead of a number.
    foreach ([['SELECT `key` AS k, `value` AS x FROM settings WHERE ' . $has('`value`'), 'Settings', '/admin/settings', 'settings:%s'],
        ['SELECT template_key AS k, body AS x FROM email_templates WHERE ' . $has('body'), 'Email template', '/admin/email-templates/%s', 'email_templates']] as [$sql, $title, $url, $table]) {
        foreach (q_all($sql, $like) as $r) {
            [$placed, $linked] = media_ids_in_text((string) $r['x'], $names);
            foreach (array_unique(array_merge($placed, $linked)) as $id) {
                $in = in_array($id, $placed, true);
                $add($id, $in ? 'Embedded in' : 'Linked in', $title, sprintf($url, $r['k']), $in ? 'pin' : 'link', sprintf($table, $r['k']));
            }
        }
    }
    return $out;
}

/**
 * Where a media item is used. Each entry: [label, title, admin url].
 * @return list<array{0:string,1:string,2:string}>
 */
function media_usage(int $id): array
{
    return array_map(static fn (array $r): array => [$r['label'], $r['title'], $r['url']], media_references($id));
}

/**
 * The visibility a media item should have for where it is used, or null to
 * leave it as it is (unused, only linked, private, or pinned by an embedded picture).
 */
function media_required_visibility(int $id): ?string
{
    $m = media_find($id);
    if (!media_attachable($m)) {
        return null;
    }
    $needs = array_diff(array_column(media_references($id), 'needs'), ['link']);
    if ($needs === [] || in_array('pin', $needs, true)) {
        return null;
    }
    return in_array('public', $needs, true) ? 'public' : 'members';
}

/**
 * Move a media item between public and members-only: its WebP variants move
 * between public/uploads (served by Apache) and storage/variants (served by
 * PHP after an access check). Originals always stay in storage/originals.
 * Returns true when something changed.
 */
function media_set_visibility(int $id, string $visibility): bool
{
    $m = media_find($id);
    if (!media_attachable($m) || !in_array($visibility, ['public', 'members'], true) || $m['visibility'] === $visibility) {
        return false;
    }
    $variants = [];
    foreach ($m['variants'] as $w => $p) {
        $rel = $m['visibility'] === 'public' ? (string) preg_replace('#^uploads/#', '', $p) : $p;
        $from = $m['visibility'] === 'public' ? BASE . '/public/' . $p : BASE . '/storage/variants/' . $p;
        $to = ($visibility === 'public' ? BASE . '/public/uploads/' : BASE . '/storage/variants/') . $rel;
        if (str_contains($rel, '..')) {
            throw new RuntimeException('Bad variant path');
        }
        if (is_file($from)) {
            media_move_file($from, $to, true);
        }
        $variants[$w] = ($visibility === 'public' ? 'uploads/' : '') . $rel;
    }
    if ($m['visibility'] === 'public' && ($share = media_share_file($m)) !== null) {
        media_erase_file($share);
    }
    db_update('media', $id, [
        'visibility' => $visibility,
        'variants' => $variants ? json_encode($variants, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) : null,
    ]);
    media_forget($id);
    return true;
}

/** Give media the visibility their uses require (members-only items keep their files members-only). */
function media_sync_visibility(array $ids): int
{
    if (db_rehearsing()) {
        return 0; // would move files
    }
    $n = 0;
    foreach (array_unique(array_filter(array_map('intval', $ids), static fn (int $i): bool => $i > 0)) as $id) {
        media_forget($id);
        $want = media_required_visibility($id);
        if ($want !== null && media_set_visibility($id, $want)) {
            $n++;
        }
    }
    return $n;
}

/** Sync every attachable media item (bin/migrate after an upgrade). */
function media_sync_all(): int
{
    return media_sync_visibility(array_map('intval', array_column(q_all("SELECT id FROM media WHERE visibility IN ('public','members')"), 'id')));
}

/** Delete the files of a media row (original and variants). */
function media_delete_files(array $m): void
{
    if (db_rehearsing()) {
        return; // the row comes back, so its files must stay
    }
    $files = [BASE . '/storage/originals/' . $m['path']];
    foreach ($m['variants'] as $p) {
        $files[] = $m['visibility'] === 'public' ? BASE . '/public/' . $p : BASE . '/storage/variants/' . $p;
    }
    if (($share = media_share_file($m)) !== null) {
        $files[] = $share;
    }
    foreach ($files as $f) {
        media_erase_file($f);
    }
}

/** Erase a media item at once, for private files and clean-up. What a person deletes goes to the bin: media_bin_put(). */
function media_delete(int $id): void
{
    $m = media_find($id);
    if ($m === null) {
        return;
    }
    if (media_usage($id) !== []) {
        throw new UploadException('This file is in use and cannot be deleted.');
    }
    q('DELETE FROM media WHERE id = ?', [$id]);
    media_delete_files($m);
    media_forget($id);
}

/** Replace a media item's file with a new one of the same kind, keeping its id. The old file goes to the bin, and texts that show it are repaired. */
function media_replace(int $id, string $tmp, string $originalName, int $size, bool $isUpload = true, ?int $userId = null): void
{
    $m = media_find($id);
    if ($m === null) {
        throw new UploadException('Media item not found.');
    }
    media_swap_check($id);
    $new = media_store($tmp, $originalName, $size, $userId ?? ($m['uploaded_by'] !== null ? (int) $m['uploaded_by'] : null), $isUpload,
        ['kind' => $m['kind'], 'visibility' => $m['visibility'], 'folder' => $m['folder'], 'title' => $m['title'], 'alt' => $m['alt'], 'focal_x' => $m['focal_x'], 'focal_y' => $m['focal_y']]);
    try {
        media_take_place($id, $new, $userId);
    } catch (Throwable $e) {
        media_delete($new);
        throw $e;
    }
}

/** Absolute path of a stored file for serving; null when outside storage. */
function media_file_path(array $m, ?int $variantWidth = null): ?string
{
    if ($variantWidth !== null) {
        if (!isset($m['variants'][$variantWidth])) {
            return null;
        }
        $root = $m['visibility'] === 'public' ? BASE . '/public' : BASE . '/storage/variants';
        $file = $root . '/' . $m['variants'][$variantWidth];
    } else {
        $root = BASE . '/storage/originals';
        $file = $root . '/' . $m['path'];
    }
    $real = realpath($file);
    $rootReal = realpath($root);
    return $real !== false && $rootReal !== false && str_starts_with($real, $rootReal . DIRECTORY_SEPARATOR) ? $real : null;
}

/** Send a file with optional single byte-range support (for seeking audio/video). */
function send_file(string $path, string $mime, string $downloadName, bool $inline, bool $public, ?string $cacheControl = null): never
{
    $size = (int) filesize($path);
    $start = 0;
    $end = $size - 1;
    $status = 200;
    $range = (string) ($_SERVER['HTTP_RANGE'] ?? '');
    if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/', $range, $m) && ($m[1] !== '' || $m[2] !== '')) {
        if ($m[1] === '') {
            $start = max(0, $size - (int) $m[2]);
        } else {
            $start = (int) $m[1];
            $end = $m[2] !== '' ? min((int) $m[2], $size - 1) : $size - 1;
        }
        if ($start > $end || $start >= $size) {
            header('Content-Range: bytes */' . $size);
            http_response_code(416);
            exit;
        }
        $status = 206;
        header('Content-Range: bytes ' . $start . '-' . $end . '/' . $size);
    }
    http_response_code($status);
    header('Content-Type: ' . $mime);
    header('Content-Length: ' . ($end - $start + 1));
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header("Content-Security-Policy: default-src 'none'; sandbox");
    header('Cache-Control: ' . ($cacheControl ?? ($public ? 'public, max-age=86400' : 'private, max-age=600')));
    $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $downloadName) ?: 'file';
    header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $safeName . '"');
    if (request_method() === 'HEAD') {
        exit;
    }
    $fh = fopen($path, 'rb');
    if ($fh === false) {
        exit;
    }
    fseek($fh, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($fh)) {
        $chunk = fread($fh, (int) min(65536, $left));
        if ($chunk === false) {
            break;
        }
        echo $chunk;
        $left -= strlen($chunk);
        flush();
    }
    fclose($fh);
    exit;
}

/** The site's share image (Site settings) for pages without a picture of their own; null when none is set. */
function share_image_default_url(): ?string
{
    return media_share_url(media_find((int) setting('site.share_image_media_id', 0) ?: null));
}

/**
 * The address of the picture for link previews; null when there is no image. Private or unusual
 * images fall back to the largest variant. PHP sends the file (Site\MediaFiles::share): the web server
 * serves only WebP from uploads/, and /media/ is closed to robots, which some preview services obey.
 * The address changes with the picture and its focal point, because WhatsApp and others keep what
 * they fetched.
 */
function media_share_url(?array $m): ?string
{
    if ($m === null || $m['kind'] !== 'image') {
        return null;
    }
    $file = media_share_make($m);
    if ($file === null) {
        return media_url($m, 1600);
    }
    $url = '/share-image/' . (int) $m['id'] . '-' . substr(hash('sha256', implode('|', [$m['path'], $m['focal_x'] ?? '', $m['focal_y'] ?? ''])), 0, 8) . '.jpg';
    $size = getimagesize($file);
    if ($size !== false) {
        share_image_facts($url, ['width' => $size[0], 'height' => $size[1], 'alt' => trim((string) ($m['alt'] ?? ''))]);
    }
    return $url;
}

/**
 * The link-preview file of a public image: a 1200 × 630 JPEG (WhatsApp does not reliably show WebP),
 * cropped around the focal point and written once beside the public variants. Null when it has none.
 */
function media_share_make(array $m): ?string
{
    if ($m['kind'] !== 'image' || $m['visibility'] !== 'public' || $m['variants'] === []) {
        return null;
    }
    $largest = (string) $m['variants'][array_key_last($m['variants'])];
    $rel = (string) preg_replace('~-\d+\.webp$~', '-share.jpg', $largest);
    if ($rel === $largest || !str_starts_with($rel, 'uploads/')) {
        return null;
    }
    $file = BASE . '/public/' . $rel;
    if (!is_file($file)) {
        $src = is_file(BASE . '/public/' . $largest) ? imagecreatefromwebp(BASE . '/public/' . $largest) : false;
        if ($src === false) {
            return null;
        }
        $sw = imagesx($src);
        $sh = imagesy($src);
        $ratio = 1200 / 630;
        [$cw, $ch] = $sw / $sh > $ratio ? [(int) round($sh * $ratio), $sh] : [$sw, (int) round($sw / $ratio)];
        $fx = max(0, min(100, (int) ($m['focal_x'] ?? 50))) / 100;
        $fy = max(0, min(100, (int) ($m['focal_y'] ?? 50))) / 100;
        $x = (int) max(0, min($sw - $cw, round($sw * $fx - $cw / 2)));
        $y = (int) max(0, min($sh - $ch, round($sh * $fy - $ch / 2)));
        $ow = min(1200, $cw);
        $oh = (int) round($ow / $ratio);
        $dst = imagecreatetruecolor($ow, $oh);
        imagefill($dst, 0, 0, (int) imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $src, 0, 0, $x, $y, $ow, $oh, $cw, $ch);
        try {
            image_save($dst, $file, 'image/jpeg', 82);
        } catch (RuntimeException) {
            return null;
        }
    }
    return $file;
}

/** L1: size and description of a link preview picture made in this request. @return array{width:int, height:int, alt:string}|null */
function share_image_facts(string $url, ?array $set = null): ?array
{
    static $facts = [];
    if ($set !== null) {
        $facts[$url] = $set;
    }
    return $facts[$url] ?? null;
}
