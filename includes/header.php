<?php
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/functions.php';
?>
<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo isset($page_title) ? $page_title . ' - ' : ''; ?>IMMOCITY - Plateforme Immobilière Marocaine
    </title>
    <link rel="stylesheet" href="/assets/css/style.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
</head>

<body>

    <!-- Header -->
    <header class="header">
        <div class="header-container">
            <a href="<?php echo getBaseUrl(); ?>/index.php" class="logo">
                <div class="logo-icon">
                    <i class="fas fa-building"></i>
                </div>
                <span>IMMOCITY</span>
            </a>

            <nav class="nav-menu">
                <a href="<?php echo getBaseUrl(); ?>/index.php">
                    <i class="fas fa-home"></i> Accueil
                </a>
                <a href="<?php echo getBaseUrl(); ?>/pages/biens/liste.php">
                    <i class="fas fa-search"></i> Rechercher
                </a>
                <?php if (isLoggedIn()): ?>
                    <a href="<?php echo getBaseUrl(); ?>/pages/biens/publier.php">
                        <i class="fas fa-plus-circle"></i> Publier
                    </a>
                    <a href="<?php echo getBaseUrl(); ?>/pages/messages/index.php">
                        <i class="fas fa-envelope"></i> Messages
                    </a>
                <?php endif; ?>
            </nav>
            <!-- Bouton Mode Sombre -->
            <button class="theme-toggle" id="themeToggle" aria-label="Basculer le mode sombre">
                <i class="fas fa-moon"></i>
            </button>
            <div class="nav-actions">
                <?php if (isLoggedIn()): ?>
                    <a href="<?php echo getBaseUrl(); ?>/pages/favoris/index.php" class="btn btn-outline">
                        <i class="fas fa-heart"></i>
                    </a>
                    <a href="<?php echo getBaseUrl(); ?>/pages/dashboard/<?php echo $_SESSION['role']; ?>.php"
                        class="btn btn-primary">
                        <i class="fas fa-user-circle"></i>
                        <?php echo e($_SESSION['prenom']); ?>
                    </a>
                    <a href="<?php echo getBaseUrl(); ?>/pages/auth/logout.php" class="btn btn-outline">
                        <i class="fas fa-sign-out-alt"></i>
                    </a>
                <?php else: ?>
                    <a href="<?php echo getBaseUrl(); ?>/pages/auth/login.php" class="btn btn-outline">
                        <i class="fas fa-sign-in-alt"></i> Connexion
                    </a>
                    <a href="<?php echo getBaseUrl(); ?>/pages/auth/register.php" class="btn btn-primary">
                        <i class="fas fa-user-plus"></i> Inscription
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Flash Messages -->
    <?php
    $flash = getFlash();
    if ($flash):
        ?>
        <div class="container">
            <div class="alert alert-<?php echo $flash['type']; ?>">
                <?php echo e($flash['message']); ?>
            </div>
        </div>
    <?php endif; ?>