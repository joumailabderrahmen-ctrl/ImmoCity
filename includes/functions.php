<?php

// Vérifier si l'utilisateur est connecté
function isLoggedIn()
{
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// Vérifier le rôle de l'utilisateur
function hasRole($role)
{
    return isset($_SESSION['role']) && $_SESSION['role'] === $role;
}

// Rediriger vers une page
function redirect($url)
{
    header("Location: " . $url);
    exit();
}

// Échapper les données pour l'affichage HTML
function e($string)
{
    return htmlspecialchars((string)($string ?? ''), ENT_QUOTES, 'UTF-8');
}

// Formater le prix
function formatPrice($price)
{
    return number_format((float)($price ?? 0), 0, ',', ' ') . ' DH';
}

// Formater la date
function formatDate($date)
{
    if (empty($date)) {
        return '';
    }
    $timestamp = strtotime((string)$date);
    return $timestamp !== false ? date('d/m/Y', $timestamp) : '';
}

// Formater la date et l'heure
function formatDateTime($datetime)
{
    if (empty($datetime)) {
        return '';
    }
    $timestamp = strtotime((string)$datetime);
    return $timestamp !== false ? date('d/m/Y à H:i', $timestamp) : '';
}

// Obtenir le temps écoulé (ex: "Il y a 2 jours")
function timeAgo($datetime)
{
    if (empty($datetime)) {
        return '';
    }
    $timestamp = strtotime((string)$datetime);
    if ($timestamp === false) {
        return '';
    }
    $diff = time() - $timestamp;

    if ($diff < 60) {
        return "À l'instant";
    } elseif ($diff < 3600) {
        $mins = floor($diff / 60);
        return "Il y a " . $mins . " minute" . ($mins > 1 ? "s" : "");
    } elseif ($diff < 86400) {
        $hours = floor($diff / 3600);
        return "Il y a " . $hours . " heure" . ($hours > 1 ? "s" : "");
    } elseif ($diff < 604800) {
        $days = floor($diff / 86400);
        return "Il y a " . $days . " jour" . ($days > 1 ? "s" : "");
    } else {
        return formatDate($datetime);
    }
}

// Générer un slug à partir d'un titre
function generateSlug($string)
{
    $string = mb_strtolower((string)($string ?? ''), 'UTF-8');
    $string = preg_replace('/[^a-z0-9\s-]/u', '', $string) ?? '';
    $string = preg_replace('/[\s-]+/', '-', $string) ?? '';
    return trim($string, '-');
}

// Vérifier le format d'email
function isValidEmail($email)
{
    return filter_var($email, FILTER_VALIDATE_EMAIL);
}

// Obtenir les initiales d'un nom
function getInitials($nom, $prenom)
{
    $first = mb_substr((string)($nom ?? ''), 0, 1, 'UTF-8');
    $second = mb_substr((string)($prenom ?? ''), 0, 1, 'UTF-8');
    return mb_strtoupper($first . $second, 'UTF-8');
}

// Récupérer l'URL de base du site
function getBaseUrl()
{
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
}

// Messages flash
function setFlash($type, $message)
{
    $_SESSION['flash'] = [
        'type' => $type,
        'message' => $message
    ];
}

function getFlash()
{
    if (isset($_SESSION['flash'])) {
        $flash = $_SESSION['flash'];
        unset($_SESSION['flash']);
        return $flash;
    }
    return null;
}

// Upload d'image
function uploadImage($file, $directory = 'uploads/')
{
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK || empty($file['tmp_name'])) {
        return false;
    }

    $targetDir = "../assets/images/" . $directory;

    if (!file_exists($targetDir)) {
        mkdir($targetDir, 0777, true);
    }

    $imageFileType = strtolower(pathinfo($file["name"] ?? '', PATHINFO_EXTENSION));
    $newFileName = uniqid() . '.' . $imageFileType;
    $targetFile = $targetDir . $newFileName;

    // Vérifier si c'est une vraie image
    $check = getimagesize($file["tmp_name"]);
    if ($check === false) {
        return false;
    }

    // Vérifier la taille du fichier (max 5MB)
    if ($file["size"] > 5000000) {
        return false;
    }

    // Autoriser certains formats
    if (!in_array($imageFileType, ['jpg', 'png', 'jpeg', 'gif'], true)) {
        return false;
    }

    if (move_uploaded_file($file["tmp_name"], $targetFile)) {
        return $directory . $newFileName;
    }

    return false;
}
?>