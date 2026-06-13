<?php
// CONFIGURACIÓN PARA MÁXIMA VELOCIDAD
set_time_limit(0);
ignore_user_abort(true);
ini_set('max_execution_time', 0);
ini_set('memory_limit', '-1');
ini_set('max_input_time', 0);
ini_set('default_socket_timeout', 0);
header('Content-Type: application/json');
ini_set('display_errors', 0);
ini_set('display_startup_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);
date_default_timezone_set('America/Mexico_City');

// Directorios
$downloadDir = 'File';
$expiryMetadataFile = $downloadDir . '/.expiry.json';
if (!file_exists($downloadDir)) {
    mkdir($downloadDir, 0777, true);
}

// Obtener acción
$action = $_GET['action'] ?? $_POST['action'] ?? null;

switch ($action) {
    case 'download':
        handleDownload();
        break;
        
    case 'check_progress':
        checkProgress();
        break;
        
    case 'get_files':
        getFiles();
        break;
        
    case 'delete_file':
        deleteFile();
        break;
        
    case 'cancel_download':
        cancelDownload();
        break;
        
    case 'check_remote_size':
        checkRemoteFileSize();
        break;
        
    case 'clean_expired':
        cleanExpiredFiles();
        break;
        
    case 'get_expiry_units':
        getExpiryUnits();
        break;

    case 'get_downloader_info':
        getDownloaderInfo();
        break;
        
    case 'uncompress':
        handleUncompress();
        break;
        
    case 'get_folder_files':
        getFolderFiles();
        break;
        
    default:
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Acción no válida']);
        break;
}

function handleDownload() {
    global $downloadDir;
    
    if (empty($_POST['url'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'URL no proporcionada']);
        return;
    }
    
    $url = trim($_POST['url']);
    if (!isValidDownloadUrl($url)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'URL inválida. Solo se permiten enlaces http o https']);
        return;
    }

    $cookies = $_POST['cookies'] ?? '';
    $cookies = preg_replace('/^cookie:\s*/i', '', trim($cookies));
    
    $fileInfo = getRemoteFileSize($url, $cookies);
    
    // Usar el nombre del archivo del header si está disponible
    $filename = $_POST['filename'] ?? $fileInfo['filename'] ?? basename(parse_url($url, PHP_URL_PATH));
    $filename = sanitizeFilename(urldecode($filename));
    
    $filepath = $downloadDir . '/' . $filename;
    $tempFilepath = $filepath . '.download';
    $expiryValue = intval($_POST['expiry_value'] ?? 0);
    $expiryUnit = $_POST['expiry_unit'] ?? 'days';
    
    // Calcular segundos según la unidad
    $expirySeconds = 0;
    switch ($expiryUnit) {
        case 'minutes':
            $expirySeconds = $expiryValue * 60;
            break;
        case 'hours':
            $expirySeconds = $expiryValue * 60 * 60;
            break;
        case 'days':
        default:
            $expirySeconds = $expiryValue * 24 * 60 * 60;
            break;
    }
    
    // Verificar tamaño del archivo
    if ($fileInfo['size'] === false || $fileInfo['size'] <= 0) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'No se pudo determinar el tamaño del archivo remoto']);
        return;
    }

    // DETECTAR EL MEJOR DOWNLOADER DISPONIBLE
    $downloader = getBestDownloader();
    
    switch ($downloader) {
        case 'aria2c':
            startAria2cDownload($url, $tempFilepath, $cookies, $filename, $fileInfo['size'], $expirySeconds);
            break;
        case 'axel':
            startAxelDownload($url, $tempFilepath, $cookies, $filename, $fileInfo['size'], $expirySeconds);
            break;
        case 'wget_optimized':
            startWgetOptimizedDownload($url, $tempFilepath, $cookies, $filename, $fileInfo['size'], $expirySeconds);
            break;
        default:
            startWgetDownload($url, $tempFilepath, $cookies, $filename, $fileInfo['size'], $expirySeconds);
            break;
    }
}

// FUNCIÓN PARA DETECTAR EL MEJOR DOWNLOADER
function getBestDownloader() {
    // Verificar aria2c (EL MÁS RÁPIDO)
    if (isCommandAvailable('aria2c')) {
        return 'aria2c';
    }
    // Verificar axel (MUY RÁPIDO)
    if (isCommandAvailable('axel')) {
        return 'axel';
    }
    // Verificar wget optimizado
    if (isCommandAvailable('wget')) {
        return 'wget_optimized';
    }
    return 'wget';
}

function sanitizeFilename($filename) {
    $filename = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $filename);
    $filename = preg_replace('/[\x00-\x1F\x7F]/', '', $filename);
    $filename = trim($filename);
    return $filename !== '' ? $filename : 'download_' . time();
}

function shouldSkipPublicFile($filename) {
    return $filename === '.' || $filename === '..' || str_starts_with($filename, '.');
}

function isValidDownloadUrl($url) {
    $parts = parse_url($url);
    if (!$parts || empty($parts['scheme']) || empty($parts['host'])) {
        return false;
    }

    return in_array(strtolower($parts['scheme']), ['http', 'https'], true);
}

// DESCARGA CON ARIA2C (MÁXIMA VELOCIDAD - 16 CONEXIONES)
function startAria2cDownload($url, $tempFilepath, $cookies, $filename, $totalSize, $expirySeconds) {
    $command = "aria2c --file-allocation=none ";
    $command .= "--max-connection-per-server=16 ";
    $command .= "--split=16 ";
    $command .= "--min-split-size=1M ";
    $command .= "--max-tries=0 ";
    $command .= "--timeout=60 ";
    $command .= "--retry-wait=3 ";
    $command .= "--check-certificate=false ";
    $command .= "--allow-overwrite=true ";
    $command .= "--auto-file-renaming=false ";
    $command .= "--continue=true ";
    $command .= "--user-agent='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36' ";
    $command .= "--max-download-limit=0 "; // Sin límite de velocidad
    $command .= "--stream-piece-selector=geom "; // Optimizado para velocidad
    
    if (!empty($cookies)) {
        $command .= "--header=" . escapeshellarg("Cookie: $cookies") . " ";
    }
    
    $command .= "-d " . escapeshellarg(dirname($tempFilepath)) . " ";
    $command .= "-o " . escapeshellarg(basename($tempFilepath)) . " ";
    $command .= escapeshellarg($url) . " > /dev/null 2>&1 & echo $!";
    
    $pid = shell_exec($command);
    
    file_put_contents("download_$filename.info", json_encode([
        'pid' => trim($pid),
        'filename' => $filename,
        'total_size' => $totalSize,
        'started_at' => time(),
        'expiry_seconds' => $expirySeconds,
        'cookies_used' => !empty($cookies),
        'downloader' => 'aria2c',
        'temp_file' => $tempFilepath
    ]));
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'total_size' => $totalSize,
        'downloader' => 'aria2c',
        'message' => 'Descarga iniciada con Aria2c TURBO (16 conexiones paralelas)'
    ]);
}

// DESCARGA CON AXEL (ALTA VELOCIDAD - 10 CONEXIONES)
function startAxelDownload($url, $tempFilepath, $cookies, $filename, $totalSize, $expirySeconds) {
    $command = "axel -n 10 "; // 10 conexiones
    $command .= "-a "; // Modo ASCII progress
    $command .= "-U 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36' ";
    $command .= "--insecure "; // Ignorar certificados SSL
    $command .= "--no-clobber "; // No sobrescribir
    $command .= "--verbose "; // Modo verbose para mejor logging
    
    if (!empty($cookies)) {
        $command .= "-H " . escapeshellarg("Cookie: $cookies") . " ";
    }
    
    $command .= "-o " . escapeshellarg($tempFilepath) . " " . escapeshellarg($url) . " > /dev/null 2>&1 & echo $!";
    
    $pid = shell_exec($command);
    
    file_put_contents("download_$filename.info", json_encode([
        'pid' => trim($pid),
        'filename' => $filename,
        'total_size' => $totalSize,
        'started_at' => time(),
        'expiry_seconds' => $expirySeconds,
        'cookies_used' => !empty($cookies),
        'downloader' => 'axel',
        'temp_file' => $tempFilepath
    ]));
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'total_size' => $totalSize,
        'downloader' => 'axel',
        'message' => 'Descarga iniciada con Axel (10 conexiones paralelas)'
    ]);
}

// WGET OPTIMIZADO PARA MÁXIMA VELOCIDAD
function startWgetOptimizedDownload($url, $tempFilepath, $cookies, $filename, $totalSize, $expirySeconds) {
    $command = "wget --no-check-certificate ";
    $command .= "--tries=0 "; // Reintentos infinitos
    $command .= "--timeout=30 ";
    $command .= "--waitretry=1 "; // Espera mínima entre reintentos
    $command .= "--continue ";
    $command .= "--progress=dot:binary ";
    $command .= "--user-agent='Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36' ";
    $command .= "--limit-rate=0 "; // Sin límite de velocidad
    $command .= "--dns-timeout=10 ";
    $command .= "--connect-timeout=10 ";
    $command .= "--read-timeout=30 ";
    
    if (!empty($cookies)) {
        $command .= "--header=" . escapeshellarg("Cookie: $cookies") . " ";
    }
    
    $command .= "-O " . escapeshellarg($tempFilepath) . " " . escapeshellarg($url) . " > /dev/null 2>&1 & echo $!";
    
    $pid = shell_exec($command);
    
    file_put_contents("download_$filename.info", json_encode([
        'pid' => trim($pid),
        'filename' => $filename,
        'total_size' => $totalSize,
        'started_at' => time(),
        'expiry_seconds' => $expirySeconds,
        'cookies_used' => !empty($cookies),
        'downloader' => 'wget_optimized',
        'temp_file' => $tempFilepath
    ]));
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'total_size' => $totalSize,
        'downloader' => 'wget_optimized',
        'message' => 'Descarga iniciada con Wget Optimizado'
    ]);
}

// WGET NORMAL (como fallback)
function startWgetDownload($url, $tempFilepath, $cookies, $filename, $totalSize, $expirySeconds) {
    $command = "wget -q --no-check-certificate --tries=0 --timeout=30 --waitretry=30 --continue";
    if (!empty($cookies)) {
        $command .= " --header=" . escapeshellarg("Cookie: $cookies");
    }
    $command .= " -O " . escapeshellarg($tempFilepath) . " " . escapeshellarg($url) . " > /dev/null 2>&1 & echo $!";
    $pid = shell_exec($command);
    
    file_put_contents("download_$filename.info", json_encode([
        'pid' => trim($pid),
        'filename' => $filename,
        'total_size' => $totalSize,
        'started_at' => time(),
        'expiry_seconds' => $expirySeconds,
        'cookies_used' => !empty($cookies),
        'downloader' => 'wget',
        'temp_file' => $tempFilepath
    ]));
    
    echo json_encode([
        'success' => true,
        'filename' => $filename,
        'total_size' => $totalSize,
        'downloader' => 'wget',
        'message' => 'Descarga iniciada con Wget'
    ]);
}

// FUNCIÓN PARA VERIFICAR DISPONIBILIDAD DE COMANDOS
function isCommandAvailable($command) {
    $output = shell_exec("which $command 2>/dev/null");
    return !empty($output);
}

// FUNCIÓN PARA OBTENER INFORMACIÓN DEL DOWNLOADER
function getDownloaderInfo() {
    $downloaders = [
        'aria2c' => [
            'available' => isCommandAvailable('aria2c'),
            'name' => 'Aria2c TURBO',
            'connections' => 16,
            'speed' => 'Máxima',
            'description' => '16 conexiones paralelas - Recomendado'
        ],
        'axel' => [
            'available' => isCommandAvailable('axel'),
            'name' => 'Axel Rápido',
            'connections' => 10,
            'speed' => 'Alta',
            'description' => '10 conexiones paralelas'
        ],
        'wget' => [
            'available' => isCommandAvailable('wget'),
            'name' => 'Wget Optimizado',
            'connections' => 1,
            'speed' => 'Media',
            'description' => 'Conexión única optimizada'
        ]
    ];
    
    echo json_encode([
        'success' => true,
        'downloaders' => $downloaders,
        'best_downloader' => getBestDownloader()
    ]);
}

// EL RESTO DE LAS FUNCIONES SE MANTIENEN IGUAL
function checkProgress() {
    global $downloadDir;
    
    if (empty($_GET['filename'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nombre de archivo no proporcionado']);
        return;
    }
    
    $filename = sanitizeFilename($_GET['filename']);
    $tempFilepath = $downloadDir . '/' . $filename . '.download';
    $filepath = $downloadDir . '/' . $filename;
    
    // Leer información de la descarga
    $infoFile = "download_$filename.info";
    if (!file_exists($infoFile)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Descarga no encontrada']);
        return;
    }
    
    $info = json_decode(file_get_contents($infoFile), true);
    $totalSize = $info['total_size'] ?? 0;
    $expirySeconds = $info['expiry_seconds'] ?? 0;
    
    // Verificar si el archivo final ya existe (descarga completada)
    if (file_exists($filepath)) {
        $downloaded = filesize($filepath);
        
        if ($downloaded == $totalSize) {
            // Establecer fecha de expiración
            if ($expirySeconds > 0) {
                $expiryTime = time() + $expirySeconds;
                touch($filepath, $expiryTime, $expiryTime);
                setExpiryMetadata($filename, $expiryTime);
            } else {
                removeExpiryMetadata($filename);
            }
            
            // Limpiar archivos temporales
            if (file_exists($tempFilepath)) {
                unlink($tempFilepath);
            }
            if (file_exists($infoFile)) {
                unlink($infoFile);
            }
            
            echo json_encode([
                'success' => true,
                'filename' => $filename,
                'downloaded' => $downloaded,
                'total_size' => $totalSize,
                'completed' => true
            ]);
            return;
        }
    }
    
    // Verificar archivo temporal
    if (file_exists($tempFilepath)) {
        $downloaded = filesize($tempFilepath);
        
        // Verificar si el proceso aún está en ejecución
        $pid = $info['pid'] ?? null;
        if ($pid && !isProcessRunning($pid)) {
            if ($downloaded == $totalSize) {
                rename($tempFilepath, $filepath);
                
                if ($expirySeconds > 0) {
                    $expiryTime = time() + $expirySeconds;
                    touch($filepath, $expiryTime, $expiryTime);
                    setExpiryMetadata($filename, $expiryTime);
                } else {
                    removeExpiryMetadata($filename);
                }
                
                unlink($infoFile);
                
                echo json_encode([
                    'success' => true,
                    'filename' => $filename,
                    'downloaded' => $downloaded,
                    'total_size' => $totalSize,
                    'completed' => true
                ]);
                return;
            }
        }
        
        echo json_encode([
            'success' => true,
            'filename' => $filename,
            'downloaded' => $downloaded,
            'total_size' => $totalSize,
            'completed' => false
        ]);
    } else {
        echo json_encode([
            'success' => false,
            'message' => 'Archivo temporal no encontrado'
        ]);
    }
}

function cancelDownload() {
    global $downloadDir;
    
    if (empty($_POST['filename'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nombre de archivo no proporcionado']);
        return;
    }
    
    $filename = sanitizeFilename($_POST['filename']);
    $infoFile = "download_$filename.info";
    
    // Leer información de la descarga para obtener el PID
    if (file_exists($infoFile)) {
        $info = json_decode(file_get_contents($infoFile), true);
        $pid = $info['pid'] ?? null;
        
        // Matar el proceso si existe
        if ($pid && isProcessRunning($pid)) {
            exec("kill " . intval($pid));
        }
    }
    
    // Eliminar todos los archivos relacionados
    $filesToDelete = [
        $downloadDir . '/' . $filename,
        $downloadDir . '/' . $filename . '.download',
        "download_$filename.info"
    ];
    
    $success = true;
    foreach ($filesToDelete as $file) {
        if (file_exists($file)) {
            if (!unlink($file)) {
                $success = false;
            }
        }
    }
    
    if ($success) {
        echo json_encode(['success' => true, 'message' => 'Descarga cancelada y archivos eliminados']);
    } else {
        echo json_encode(['success' => false, 'message' => 'Descarga cancelada pero algunos archivos no se pudieron eliminar']);
    }
}

function isProcessRunning($pid) {
    if (empty($pid)) {
        return false;
    }
    $pid = intval($pid);
    
    if (file_exists("/proc/$pid")) {
        return true;
    }
    
    exec("ps -p " . $pid, $output);
    return count($output) > 1;
}

function checkRemoteFileSize() {
    if (empty($_POST['url'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'URL no proporcionada']);
        return;
    }
    
    $url = trim($_POST['url']);
    if (!isValidDownloadUrl($url)) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'URL inválida. Solo se permiten enlaces http o https']);
        return;
    }

    $cookies = $_POST['cookies'] ?? '';
    $cookies = preg_replace('/^cookie:\s*/i', '', trim($cookies));
    
    $fileInfo = getRemoteFileSize($url, $cookies);
    
    if ($fileInfo['size'] === false) {
        echo json_encode(['success' => false, 'message' => 'No se pudo verificar el tamaño del archivo remoto']);
    } else {
        echo json_encode([
            'success' => true,
            'size' => $fileInfo['size'],
            'filename' => $fileInfo['filename']
        ]);
    }
}

function getFiles() {
    global $downloadDir;
    
    $files = [];
    $dir = opendir($downloadDir);
    $now = time();
    
    cleanExpiredFiles();
    
    while (($file = readdir($dir)) !== false) {
        if (!shouldSkipPublicFile($file) && !str_ends_with($file, '.download')) {
            $filepath = $downloadDir . '/' . $file;
            
            if (file_exists($filepath)) {
                $expiresAt = getExpiryTimestamp($file, $filepath);
                $expires_at = ($expiresAt !== null) ? date('Y-m-d H:i:s', $expiresAt) : null;
                
                $size = is_dir($filepath) ? getDirSize($filepath) : filesize($filepath);
                
                $files[] = [
                    'filename' => $file,
                    'size' => $size,
                    'expires_at' => $expires_at,
                    'is_dir' => is_dir($filepath)
                ];
            }
        }
    }
    
    closedir($dir);
    echo json_encode(['success' => true, 'files' => $files]);
}

function isFileExpired($filepath) {
    if (!file_exists($filepath)) return true;

    $filename = basename($filepath);
    $expiresAt = getExpiryTimestamp($filename, $filepath);
    return ($expiresAt !== null && $expiresAt <= time());
}

function readExpiryMetadata() {
    global $expiryMetadataFile;

    if (!file_exists($expiryMetadataFile)) {
        return [];
    }

    $data = json_decode(file_get_contents($expiryMetadataFile), true);
    return is_array($data) ? $data : [];
}

function writeExpiryMetadata($metadata) {
    global $expiryMetadataFile;

    @file_put_contents($expiryMetadataFile, json_encode($metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

function setExpiryMetadata($filename, $expiresAt) {
    $metadata = readExpiryMetadata();
    $metadata[$filename] = intval($expiresAt);
    writeExpiryMetadata($metadata);
}

function removeExpiryMetadata($filename) {
    $metadata = readExpiryMetadata();
    if (array_key_exists($filename, $metadata)) {
        unset($metadata[$filename]);
        writeExpiryMetadata($metadata);
    }
}

function getExpiryTimestamp($filename, $filepath) {
    $metadata = readExpiryMetadata();
    if (isset($metadata[$filename]) && intval($metadata[$filename]) > 0) {
        return intval($metadata[$filename]);
    }

    $filemtime = filemtime($filepath);
    if ($filemtime > time()) {
        setExpiryMetadata($filename, $filemtime);
        return $filemtime;
    }

    return null;
}

function cleanExpiredFiles() {
    global $downloadDir;
    
    $dir = opendir($downloadDir);
    $cleaned = false;
    $now = time();
    
    while (($file = readdir($dir)) !== false) {
        if (!shouldSkipPublicFile($file) && !str_ends_with($file, '.download')) {
            $filepath = $downloadDir . '/' . $file;
            
            if (isFileExpired($filepath)) {
                deleteRecursive($filepath);
                
                $tempFile = $filepath . '.download';
                if (file_exists($tempFile)) deleteRecursive($tempFile);
                
                $infoFile = "download_$file.info";
                if (file_exists($infoFile)) deleteRecursive($infoFile);

                removeExpiryMetadata($file);
                
                $cleaned = true;
            }
        }
    }
    
    closedir($dir);
    return $cleaned;
}

function deleteFile() {
    global $downloadDir;
    
    if (empty($_POST['filename'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nombre de archivo no proporcionado']);
        return;
    }
    
    $filename = sanitizeFilename($_POST['filename']);
    $filepath = $downloadDir . '/' . $filename;
    
    if (file_exists($filepath)) {
        if (deleteRecursive($filepath)) {
            $tempFile = $filepath . '.download';
            if (file_exists($tempFile)) {
                deleteRecursive($tempFile);
            }
            
            $infoFile = "download_$filename.info";
            if (file_exists($infoFile)) {
                deleteRecursive($infoFile);
            }

            removeExpiryMetadata($filename);
            
            echo json_encode(['success' => true]);
        } else {
            http_response_code(500);
            echo json_encode(['success' => false, 'message' => 'No se pudo eliminar el archivo o directorio']);
        }
    } else {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Archivo no encontrado']);
    }
}

function getRemoteFileSize($url, $cookies = '') {
    $cookies = preg_replace('/^cookie:\s*/i', '', trim($cookies));
    $ch = curl_init($url);
    
    // Configuración básica
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_HEADER, true);
    curl_setopt($ch, CURLOPT_NOBODY, true);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
    curl_setopt($ch, CURLOPT_TIMEOUT, 3);
    
    if (!empty($cookies)) {
        curl_setopt($ch, CURLOPT_COOKIE, $cookies);
    }
    
    $response = curl_exec($ch);
    $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
    $headers = substr($response, 0, $header_size);
    
    // Extraer nombre de archivo de diferentes formas
    $filename = urldecode(getFilenameFromHeaders($headers, $url));
    
    $result = [
        'size' => false,
        'filename' => $filename
    ];
    
    // Buscar Content-Length para el tamaño
    if (preg_match('/Content-Length:\s(\d+)/i', $headers, $matches)) {
        $result['size'] = $matches[1];
    }
    
    // Si no encontramos tamaño con HEAD, intentar con GET parcial
    if ($result['size'] === false) {
        curl_setopt($ch, CURLOPT_NOBODY, false);
        curl_setopt($ch, CURLOPT_RANGE, '0-0');
        $response = curl_exec($ch);
        
        if (!curl_errno($ch)) {
            $header_size = curl_getinfo($ch, CURLINFO_HEADER_SIZE);
            $headers = substr($response, 0, $header_size);
            
            if (preg_match('/Content-Range:\sbytes\s\d+-\d+\/(\d+)/i', $headers, $matches)) {
                $result['size'] = $matches[1];
            }
            
            // Verificar nuevamente el nombre por si cambió en la redirección
            $newFilename = getFilenameFromHeaders($headers, $url);
            if ($newFilename !== $filename) {
                $result['filename'] = $newFilename;
            }
        }
    }
    
    curl_close($ch);
    
    return $result;
}

function getFilenameFromHeaders($headers, $url) {
    $filename = basename(parse_url($url, PHP_URL_PATH));
    
    // Patrón mejorado que captura nombres entre comillas con espacios
    $patterns = [
        // Para nombres entre comillas: "archivo con espacios.mp4"
        '/content-disposition:\s*.*filename\*?=["\']([^"\']+)["\']/i',
        // Para nombres sin comillas pero con espacios: filename=archivo con espacios.mp4
        '/content-disposition:\s*.*filename\*?=([^;\r\n]+)/i',
        // Headers alternativos con espacios
        '/(?:x-filename|x-suggested-filename|file-name):\s*([^\r\n]+)/i'
    ];
    
    foreach ($patterns as $pattern) {
        if (preg_match($pattern, $headers, $matches)) {
            $potentialName = trim($matches[1]);
            
            // Limpiar parámetros adicionales (como ?token=xxx)
            $potentialName = strtok($potentialName, '?');
            
            // Decodificar URL y eliminar comillas sobrantes
            $potentialName = urldecode(trim($potentialName, " \t\n\r\0\x0B\"'"));
            
            if (!empty($potentialName)) {
                $filename = $potentialName;
                break;
            }
        }
    }
    
    // Manejo especial para RFC 5987 (filename*=UTF-8'')
    if (preg_match('/filename\*=utf-8\'\'([^\s;]+)/i', $headers, $matches)) {
        $filename = urldecode($matches[1]);
    }
    
    // Limpieza final del nombre (conservando espacios)
    $filename = str_replace(['/', '\\', ':', '*', '?', '"', '<', '>', '|'], '_', $filename);
    $filename = trim($filename);
    
    // Validación final
    if (empty($filename) || $filename === '/') {
        $filename = basename(parse_url($url, PHP_URL_PATH)) ?: 'download_' . time();
    }
    
    return $filename;
}

function getExpiryUnits() {
    echo json_encode([
        'success' => true,
        'units' => [
            ['value' => 'minutes', 'label' => 'Minutos'],
            ['value' => 'hours', 'label' => 'Horas'],
            ['value' => 'days', 'label' => 'Días']
        ]
    ]);
}

function handleUncompress() {
    global $downloadDir;
    
    if (empty($_POST['filename'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Nombre de archivo no proporcionado']);
        return;
    }
    
    $filename = sanitizeFilename($_POST['filename']);
    $password = $_POST['password'] ?? '';
    
    $filepath = $downloadDir . '/' . $filename;
    
    if (!file_exists($filepath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'El archivo no existe en el servidor']);
        return;
    }
    
    // Obtener la extensión
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($ext, ['zip', 'rar', '7z', 'tar', 'gz', 'bz2', 'xz'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Formato de archivo no soportado para descompresión (' . $ext . ')']);
        return;
    }
    
    // Carpeta de destino (se descomprimirá en una carpeta con el mismo nombre del archivo sin extensión)
    $filenameWithoutExt = pathinfo($filename, PATHINFO_FILENAME);
    // Quitar el sufijo de parte (ej. .part1, .part01) de archivos rar multipartes
    $filenameWithoutExt = preg_replace('/\.part\d+$/i', '', $filenameWithoutExt);
    $destDir = $downloadDir . '/' . $filenameWithoutExt;
    
    // Si la carpeta ya existe, le agregamos un sufijo único para evitar sobrescribir carpetas existentes
    $counter = 1;
    $finalDestDir = $destDir;
    while (file_exists($finalDestDir)) {
        $finalDestDir = $destDir . '_' . $counter;
        $counter++;
    }
    $destDir = $finalDestDir;
    
    mkdir($destDir, 0777, true);
    
    // Usar 7z para la descompresión redirigiendo stdin desde /dev/null para evitar bloqueos
    $command = "7z x ";
    if ($password !== '') {
        $command .= "-p" . escapeshellarg($password) . " ";
    } else {
        $command .= "-p- "; // Indica no pedir contraseña interactiva si no se provee
    }
    $command .= "-y "; // Responder Sí a todo (sobrescribir)
    $command .= "-o" . escapeshellarg($destDir) . " "; // Carpeta de salida (sin espacio entre -o y la ruta)
    $command .= escapeshellarg($filepath) . " < /dev/null 2>&1";
    
    exec($command, $output, $returnCode);
    
    if ($returnCode === 0) {
        // Asignar los permisos correctos a los archivos extraídos
        exec("chown -R bywarrior:www-data " . escapeshellarg($destDir));
        exec("chmod -R 2775 " . escapeshellarg($destDir));
        
        // Heredar la fecha de expiración (mtime) del archivo comprimido original
        $originalMtime = filemtime($filepath);
        if ($originalMtime > 0) {
            @touch($destDir, $originalMtime, $originalMtime);
            if ($originalMtime > time()) {
                setExpiryMetadata(basename($destDir), $originalMtime);
            }
        }
        
        echo json_encode([
            'success' => true,
            'message' => 'Archivo descomprimido con éxito en ' . basename($destDir),
            'dest_dir' => basename($destDir)
        ]);
    } else {
        // Si falló, remover el directorio vacío creado si no se extrajo nada
        if (count(glob("$destDir/*")) === 0) {
            @rmdir($destDir);
        }
        
        $outputStr = implode("\n", $output);
        $errorMessage = 'Error al descomprimir.';
        if (stripos($outputStr, 'Wrong password') !== false || stripos($outputStr, 'Incorrect password') !== false || stripos($outputStr, 'Password Error') !== false) {
            $errorMessage = 'Contraseña incorrecta o el archivo está cifrado y no se especificó contraseña.';
        }
        
        echo json_encode([
            'success' => false,
            'message' => $errorMessage,
            'details' => $outputStr
        ]);
    }
}

function deleteRecursive($path) {
    if (!file_exists($path)) {
        return true;
    }
    
    if (is_dir($path) && !is_link($path)) {
        $items = scandir($path);
        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            if (!deleteRecursive($path . '/' . $item)) {
                return false;
            }
        }
        return rmdir($path);
    }
    
    return unlink($path);
}

function getDirSize($dir) {
    $size = 0;
    if (!is_dir($dir)) return 0;
    
    try {
        $files = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            $size += $file->getSize();
        }
    } catch (Exception $e) {
        $size = 4096;
    }
    return $size;
}

function getFolderFiles() {
    global $downloadDir;
    
    if (empty($_GET['folder'])) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Carpeta no especificada']);
        return;
    }
    
    $folder = sanitizeFilename($_GET['folder']);
    $folderPath = $downloadDir . '/' . $folder;
    
    if (!file_exists($folderPath) || !is_dir($folderPath)) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'La carpeta no existe']);
        return;
    }
    
    $rawFiles = getFilesRecursively($folderPath, $downloadDir);
    
    echo json_encode(['success' => true, 'files' => $rawFiles]);
}

function getFilesRecursively($dir, $baseDir, &$result = []) {
    $items = scandir($dir);
    foreach ($items as $item) {
        if (shouldSkipPublicFile($item)) {
            continue;
        }
        $path = $dir . '/' . $item;
        if (is_dir($path)) {
            getFilesRecursively($path, $baseDir, $result);
        } else {
            // Obtener ruta relativa respecto al directorio base ('File/')
            $relativePath = ltrim(substr($path, strlen($baseDir)), '/');
            $result[] = [
                'filename' => basename($path),
                'rel_path' => $relativePath,
                'size' => @filesize($path) ?: 0,
                'is_dir' => false
            ];
        }
    }
    return $result;
}
?>
