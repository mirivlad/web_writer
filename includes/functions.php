<?php
// includes/functions.php

function is_logged_in() {
    return isset($_SESSION['user_id']);
}

function require_login() {
    if (!is_logged_in()) {
        header('Location: login.php');
        exit;
    }
}

function generate_csrf_token() {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verify_csrf_token($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}


function e($string) {
    return htmlspecialchars($string, ENT_QUOTES, 'UTF-8');
}

function redirect($url) {
    header("Location: " . $url);
    exit;
}

function transliterate($text) {
    $cyr = [
        'а','б','в','г','д','е','ё','ж','з','и','й','к','л','м','н','о','п',
        'р','с','т','у','ф','х','ц','ч','ш','щ','ъ','ы','ь','э','ю','я',
        'А','Б','В','Г','Д','Е','Ё','Ж','З','И','Й','К','Л','М','Н','О','П',
        'Р','С','Т','У','Ф','Х','Ц','Ч','Ш','Щ','Ъ','Ы','Ь','Э','Ю','Я',
        ' ',',','!','?',':',';','"','\'','(',')','[',']','{','}'
    ];
    
    $lat = [
        'a','b','v','g','d','e','yo','zh','z','i','y','k','l','m','n','o','p',
        'r','s','t','u','f','h','ts','ch','sh','sht','a','i','y','e','yu','ya',
        'A','B','V','G','D','E','Yo','Zh','Z','I','Y','K','L','M','N','O','P',
        'R','S','T','U','F','H','Ts','Ch','Sh','Sht','A','I','Y','E','Yu','Ya',
        '_','_','_','_','_','_','_','_','_','_','_','_','_','_'
    ];
    
    return str_replace($cyr, $lat, $text);
}

// Функция для очистки имени файла
function cleanFilename($filename) {
    // Сначала транслитерируем
    $filename = transliterate($filename);
    
    // Затем убираем оставшиеся недопустимые символы
    $filename = preg_replace('/[^a-zA-Z0-9_\-\.]/', '_', $filename);
    
    // Убираем множественные подчеркивания
    $filename = preg_replace('/_{2,}/', '_', $filename);
    
    // Убираем подчеркивания с начала и конца
    $filename = trim($filename, '_');
    
    // Если после очистки имя файла пустое, используем стандартное
    if (empty($filename)) {
        $filename = 'book';
    }
    
    // Ограничиваем длину имени файла
    if (strlen($filename) > 100) {
        $filename = substr($filename, 0, 100);
    }
    
    return $filename;
}

// Treat uploads as untrusted bytes. Never use a client-supplied filename.
function storeWriterImage($file, $directory, $prefix, $maxBytes, $maxWidth, $maxHeight) {
    $error = ['success' => false, 'error' => 'Не удалось обработать изображение'];
    if (!is_array($file) || ($file['error'] ?? null) !== UPLOAD_ERR_OK ||
        !is_string($file['tmp_name'] ?? null) || !is_uploaded_file($file['tmp_name'])) {
        return $error;
    }
    $size = filesize($file['tmp_name']);
    if ($size === false || $size < 1 || $size > $maxBytes) {
        return ['success' => false, 'error' => 'Недопустимый размер файла'];
    }
    if (!extension_loaded('gd') || !extension_loaded('fileinfo')) {
        error_log('Writer image upload requires GD and Fileinfo');
        return $error;
    }
    $bytes = file_get_contents($file['tmp_name'], false, null, 0, $maxBytes + 1);
    if ($bytes === false || strlen($bytes) !== $size) {
        return $error;
    }
    $info = @getimagesizefromstring($bytes);
    $mime = (new finfo(FILEINFO_MIME_TYPE))->buffer($bytes);
    $allowed = [IMAGETYPE_JPEG => 'image/jpeg', IMAGETYPE_PNG => 'image/png',
        IMAGETYPE_GIF => 'image/gif', IMAGETYPE_WEBP => 'image/webp'];
    if (!$info || !isset($allowed[$info[2]]) || $mime !== $allowed[$info[2]]) {
        return ['success' => false, 'error' => 'Разрешены только JPG, PNG, GIF и WebP'];
    }
    [$width, $height] = $info;
    if ($width < 1 || $height < 1 || $width > 8000 || $height > 8000 ||
        $width * $height > 12000000) {
        return ['success' => false, 'error' => 'Слишком большое разрешение изображения'];
    }
    $source = @imagecreatefromstring($bytes);
    unset($bytes);
    if (!$source) {
        return $error;
    }
    $scale = min(1, $maxWidth / $width, $maxHeight / $height);
    $w = max(1, (int) round($width * $scale));
    $h = max(1, (int) round($height * $scale));
    $image = imagecreatetruecolor($w, $h);
    if (!$image) {
        return $error;
    }
    $jpeg = $info[2] === IMAGETYPE_JPEG;
    if (!$jpeg) {
        imagealphablending($image, false);
        imagesavealpha($image, true);
        imagefill($image, 0, 0, imagecolorallocatealpha($image, 0, 0, 0, 127));
    }
    if (!imagecopyresampled($image, $source, 0, 0, 0, 0, $w, $h, $width, $height)) {
        return $error;
    }
    if (!is_dir($directory) && !mkdir($directory, 0750, true) && !is_dir($directory)) {
        return $error;
    }
    $filename = $prefix . bin2hex(random_bytes(16)) . ($jpeg ? '.jpg' : '.png');
    $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $filename;
    $temp = tempnam($directory, 'image-');
    if ($temp === false) {
        return $error;
    }
    try {
        $ok = $jpeg ? imagejpeg($image, $temp, 85) : imagepng($image, $temp, 6);
        if (!$ok || filesize($temp) < 1 || !chmod($temp, 0640) || !rename($temp, $path)) {
            return $error;
        }
        return ['success' => true, 'filename' => $filename];
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }
}

function handleCoverUpload($file, $book_id) {
    global $pdo;
    $result = storeWriterImage($file, COVERS_PATH, 'cover_' . (int)$book_id . '_', 5 * 1024 * 1024, 800, 1200);
    if ($result['success']) {
        $bookModel = new Book($pdo);
        $bookModel->deleteCover($book_id);
    }
    return $result;
}

function handleAvatarUpload($file, $user_id) {
    global $pdo;
    $result = storeWriterImage($file, AVATARS_PATH, 'avatar_' . (int)$user_id . '_', 2 * 1024 * 1024, 200, 200);
    if ($result['success']) {
        $userModel = new User($pdo);
        $user = $userModel->findById($user_id);
        $old = $user['avatar'] ?? '';
        if ($old !== '' && basename($old) === $old && is_file(AVATARS_PATH . $old)) {
            unlink(AVATARS_PATH . $old);
        }
    }
    return $result;
}

function deleteUserAvatar($user_id) {
    global $pdo;
    
    $userModel = new User($pdo);
    $user = $userModel->findById($user_id);
    
    if (!empty($user['avatar'])) {
        $file_path = AVATARS_PATH . $user['avatar'];
        if (file_exists($file_path)) {
            unlink($file_path);
        }
        
        // Обновляем запись в БД
        $stmt = $pdo->prepare("UPDATE users SET avatar = NULL WHERE id = ?");
        return $stmt->execute([$user_id]);
    }
    
    return true;
}

function checkRateLimit($pdo, $ip, $max_attempts = 5, $timeframe = 60) {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) FROM login_attempts 
        WHERE ip_address = ? AND attempted_at > NOW() - INTERVAL ? SECOND
    ");
    $stmt->execute([$ip, $timeframe]);
    $count = $stmt->fetchColumn();
    
    return $count < $max_attempts;
}

function logLoginAttempt($pdo, $ip, $username) {
    $stmt = $pdo->prepare("INSERT INTO login_attempts (ip_address, username) VALUES (?, ?)");
    return $stmt->execute([$ip, $username]);
}

function clearLoginAttempts($pdo, $ip) {
    $stmt = $pdo->prepare("DELETE FROM login_attempts WHERE ip_address = ?");
    return $stmt->execute([$ip]);
}
?>