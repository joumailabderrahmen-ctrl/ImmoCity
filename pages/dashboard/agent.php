<?php
$page_title = "Dashboard Agent";
require_once '../../includes/header.php';

if (!isLoggedIn() || !hasRole('agent')) {
    setFlash('danger', 'Accès non autorisé');
    redirect('../auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Statistiques Agent
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = :user_id1 AND statut = 'disponible') as biens_actifs,
    (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = :user_id2 AND statut = 'vendu') as biens_vendus,
    (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = :user_id3 AND statut = 'loué') as biens_loues,
    (SELECT SUM(vue_count) FROM Bien WHERE id_utilisateur = :user_id4) as total_vues,
    (SELECT COUNT(*) FROM Visite v JOIN Bien b ON v.id_bien = b.id_bien WHERE b.id_utilisateur = :user_id5) as total_visites,
    (SELECT COUNT(*) FROM Transaction t JOIN Bien b ON t.id_bien = b.id_bien WHERE b.id_utilisateur = :user_id6 AND t.statut = 'finalisée') as transactions_reussies";
$stmt_stats = $db->prepare($stats_query);

// Correction de la boucle de binding
$params = [
    ':user_id1' => $user_id,
    ':user_id2' => $user_id,
    ':user_id3' => $user_id,
    ':user_id4' => $user_id,
    ':user_id5' => $user_id,
    ':user_id6' => $user_id
];

foreach ($params as $key => $value) {
    $stmt_stats->bindParam($key, $value);
}
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Mes biens les plus performants - Version corrigée avec ANY_VALUE()
$query_top_biens = "SELECT 
    b.id_bien,
    ANY_VALUE(b.titre) as titre,
    ANY_VALUE(b.prix) as prix,
    ANY_VALUE(b.vue_count) as vue_count,
    ANY_VALUE(b.statut) as statut,
    ANY_VALUE(b.surface) as surface,
    ANY_VALUE(b.adresse_complete) as adresse,
    ANY_VALUE(b.date_creation) as date_publication,
    ANY_VALUE(t.nom_type) as nom_type,
    ANY_VALUE(q.nom_quartier) as nom_quartier,
    ANY_VALUE(m.url_media) as url_media,
    COUNT(DISTINCT f.id_favori) as nb_favoris,
    COUNT(DISTINCT v.id_visite) as nb_visites
FROM Bien b
LEFT JOIN Type t ON b.id_type = t.id_type
LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
LEFT JOIN Media m ON b.id_bien = m.id_bien AND m.is_principal = 1
LEFT JOIN Favoris f ON b.id_bien = f.id_bien
LEFT JOIN Visite v ON b.id_bien = v.id_bien
WHERE b.id_utilisateur = :user_id
GROUP BY b.id_bien
ORDER BY b.vue_count DESC
LIMIT 5";

$stmt_top = $db->prepare($query_top_biens);
$stmt_top->bindParam(':user_id', $user_id);
$stmt_top->execute();
$top_biens = $stmt_top->fetchAll();

// Visites à venir
$query_visites = "SELECT v.*, b.titre, b.id_bien, u.prenom, u.nom, u.num_telephone as client_tel
                  FROM Visite v
                  JOIN Bien b ON v.id_bien = b.id_bien
                  JOIN Utilisateur u ON v.id_client = u.id_utilisateur
                  WHERE b.id_utilisateur = :user_id AND v.statut = 'planifiée'
                  ORDER BY v.date_visite ASC
                  LIMIT 10";
$stmt_visites = $db->prepare($query_visites);
$stmt_visites->bindParam(':user_id', $user_id);
$stmt_visites->execute();
$visites = $stmt_visites->fetchAll();

// Demandes récentes (messages)
$query_demandes = "SELECT m.*, u.prenom, u.nom, u.num_telephone, b.titre as bien_titre, b.id_bien
                   FROM Message m
                   JOIN Utilisateur u ON m.id_expediteur = u.id_utilisateur
                   JOIN Bien b ON m.id_bien = b.id_bien
                   WHERE m.id_destinataire = :user_id AND m.lu = 0
                   ORDER BY m.date_envoi DESC
                   LIMIT 5";
$stmt_demandes = $db->prepare($query_demandes);
$stmt_demandes->bindParam(':user_id', $user_id);
$stmt_demandes->execute();
$demandes = $stmt_demandes->fetchAll();

// Fonctions utilitaires (à ajouter si elles n'existent pas)
if (!function_exists('e')) {
    function e($string)
    {
        return htmlspecialchars($string ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('timeAgo')) {
    function timeAgo($date)
    {
        $timestamp = strtotime($date);
        $diff = time() - $timestamp;

        if ($diff < 60)
            return "À l'instant";
        if ($diff < 3600)
            return floor($diff / 60) . " min";
        if ($diff < 86400)
            return floor($diff / 3600) . " h";
        if ($diff < 2592000)
            return floor($diff / 86400) . " j";
        if ($diff < 31536000)
            return floor($diff / 2592000) . " mois";
        return floor($diff / 31536000) . " ans";
    }
}
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <!-- En-tête Agent -->
    <div style="background: linear-gradient(135deg, #f5a623 0%, #f39c12 100%); 
                color: white; padding: 2rem; border-radius: 12px; margin-bottom: 2rem;">
        <h1 style="margin-bottom: 0.5rem;">
            <i class="fas fa-user-tie"></i> Dashboard Agent -
            <?php echo e($_SESSION['prenom'] . ' ' . $_SESSION['nom']); ?>
        </h1>
        <p style="opacity: 0.9;">Gérez votre portefeuille de biens et vos clients</p>
    </div>

    <!-- Statistiques Clés -->
    <div
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Biens Actifs</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['biens_actifs'] ?? 0; ?></h2>
                </div>
                <i class="fas fa-home" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Vendus</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo $stats['biens_vendus'] ?? 0; ?>
                    </h2>
                </div>
                <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Vues Totales</p>
                    <h2 style="font-size: 2rem; color: var(--info);">
                        <?php echo number_format($stats['total_vues'] ?? 0); ?>
                    </h2>
                </div>
                <i class="fas fa-eye" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Visites</p>
                    <h2 style="font-size: 2rem; color: var(--warning);"><?php echo $stats['total_visites'] ?? 0; ?></h2>
                </div>
                <i class="fas fa-calendar" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Transactions</p>
                    <h2 style="font-size: 2rem; color: var(--success);">
                        <?php echo $stats['transactions_reussies'] ?? 0; ?>
                    </h2>
                </div>
                <i class="fas fa-handshake" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Demandes</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo count($demandes); ?></h2>
                </div>
                <i class="fas fa-envelope" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
    </div>

    <!-- Actions Rapides -->
    <div
        style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
        <h3 style="margin-bottom: 1rem; color: var(--primary-color);">
            <i class="fas fa-bolt"></i> Actions Rapides
        </h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1rem;">
            <a href="../profil/index.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-user-edit"></i> Mon profil
            </a>
            <a href="../biens/publier.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-plus-circle"></i> Publier un bien
            </a>
            <a href="../messages/index.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-envelope"></i> Messages (<?php echo count($demandes); ?>)
            </a>
            <a href="../biens/mes-biens.php" class="btn btn-primary" style="text-align: center;">
                <i class="fa-solid fa-pen-to-square"></i> Gérer les biens
            </a>
            <a href="../visites/index.php" class="btn btn-primary" style="text-align: center;">
                <i class="fas fa-calendar"></i> Gérer les visites
            </a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 2fr 1fr; gap: 2rem;">
        <!-- Mes Biens Performants -->
        <div>
            <div
                style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
                <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-star"></i> Biens les Plus Performants
                </h2>

                <?php foreach ($top_biens as $bien): ?>
                    <div
                        style="display: flex; gap: 1rem; padding: 1rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                        <img src="<?php echo $bien['url_media'] ? '../../' . $bien['url_media'] : '../../assets/images/placeholder.jpg'; ?>"
                            alt="<?php echo e($bien['titre']); ?>"
                            style="width: 120px; height: 90px; object-fit: cover; border-radius: 8px;">
                        <div style="flex: 1;">
                            <h4 style="margin-bottom: 0.5rem;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>"
                                    style="color: var(--text-dark);">
                                    <?php echo e($bien['titre']); ?>
                                </a>
                            </h4>
                            <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.5rem;">
                                <?php echo e($bien['nom_quartier']); ?>
                            </p>
                            <p style="color: var(--primary-color); font-weight: bold; margin-bottom: 0.5rem;">
                                <?php echo isset($bien['prix']) ? formatPrice($bien['prix']) : 'N/A'; ?>
                            </p>
                            <div
                                style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; font-size: 0.85rem;">
                                <span
                                    style="background: var(--bg-light); padding: 0.25rem 0.5rem; border-radius: 4px; text-align: center;">
                                    <i class="fas fa-eye"></i> <?php echo $bien['vue_count'] ?? 0; ?>
                                </span>
                                <span
                                    style="background: var(--bg-light); padding: 0.25rem 0.5rem; border-radius: 4px; text-align: center;">
                                    <i class="fas fa-heart"></i> <?php echo $bien['nb_favoris'] ?? 0; ?>
                                </span>
                                <span
                                    style="background: var(--bg-light); padding: 0.25rem 0.5rem; border-radius: 4px; text-align: center;">
                                    <i class="fas fa-calendar"></i> <?php echo $bien['nb_visites'] ?? 0; ?>
                                </span>
                            </div>
                        </div>
                        <div style="display: flex; flex-direction: column; gap: 0.5rem;">
                            <a href="../biens/modifier.php?id=<?php echo $bien['id_bien']; ?>" class="btn btn-outline"
                                style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                <i class="fas fa-edit"></i>
                            </a>
                            <span style="padding: 0.25rem 0.75rem; border-radius: 20px; text-align: center; font-size: 0.75rem;
                                         background: <?php echo ($bien['statut'] ?? '') == 'disponible' ? 'var(--success)' : 'var(--text-light)'; ?>; 
                                         color: white;">
                                <?php echo ucfirst($bien['statut'] ?? 'indéfini'); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>

            <!-- Demandes Récentes -->
            <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
                <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-inbox"></i> Demandes Récentes
                </h2>

                <?php if (count($demandes) > 0): ?>
                    <?php foreach ($demandes as $demande): ?>
                        <div
                            style="padding: 1rem; border-left: 4px solid var(--info); background: var(--bg-light); border-radius: 8px; margin-bottom: 1rem;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                                <strong><?php echo e($demande['prenom'] . ' ' . $demande['nom']); ?></strong>
                                <span style="font-size: 0.85rem; color: var(--text-light);">
                                    <?php echo timeAgo($demande['date_envoi']); ?>
                                </span>
                            </div>
                            <p style="color: var(--text-dark); margin-bottom: 0.5rem;">
                                <strong>Bien:</strong>
                                <a href="../biens/detail.php?id=<?php echo $demande['id_bien']; ?>">
                                    <?php echo e($demande['bien_titre']); ?>
                                </a>
                            </p>
                            <p style="font-size: 0.9rem; color: var(--text-light); margin-bottom: 0.5rem;">
                                <?php echo substr(e($demande['contenu']), 0, 100); ?>...
                            </p>
                            <div style="display: flex; gap: 0.5rem;">
                                <a href="../messages/index.php?view=<?php echo $demande['id_message']; ?>"
                                    class="btn btn-primary" style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                    <i class="fas fa-reply"></i> Répondre
                                </a>
                                <?php if ($demande['num_telephone']): ?>
                                    <a href="tel:<?php echo $demande['num_telephone']; ?>" class="btn btn-success"
                                        style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                        <i class="fas fa-phone"></i> Appeler
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 2rem;">
                        Aucune demande récente
                    </p>
                <?php endif; ?>
            </div>
        </div>

        <!-- Sidebar - Visites à venir -->
        <div>
            <div
                style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); position: sticky; top: 100px;">
                <h3 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-calendar-alt"></i> Visites à Venir
                </h3>

                <?php if (count($visites) > 0): ?>
                    <?php foreach ($visites as $visite): ?>
                        <div
                            style="padding: 1rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                            <div
                                style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 0.5rem;">
                                <div style="flex: 1;">
                                    <div style="font-weight: bold; color: var(--primary-color); margin-bottom: 0.25rem;">
                                        <?php echo date('d/m/Y', strtotime($visite['date_visite'])); ?>
                                    </div>
                                    <div style="font-weight: bold; font-size: 1.1rem; margin-bottom: 0.25rem;">
                                        <?php echo date('H:i', strtotime($visite['date_visite'])); ?>
                                    </div>
                                </div>
                                <span
                                    style="background: var(--success); color: white; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.75rem;">
                                    <?php echo $visite['duree_estimee']; ?> min
                                </span>
                            </div>

                            <h4 style="font-size: 0.95rem; margin-bottom: 0.5rem;">
                                <a href="../biens/detail.php?id=<?php echo $visite['id_bien']; ?>">
                                    <?php echo e($visite['titre']); ?>
                                </a>
                            </h4>

                            <p style="font-size: 0.85rem; color: var(--text-light); margin-bottom: 0.5rem;">
                                <i class="fas fa-user"></i> <?php echo e($visite['prenom'] . ' ' . $visite['nom']); ?>
                            </p>

                            <?php if ($visite['client_tel']): ?>
                                <a href="tel:<?php echo $visite['client_tel']; ?>"
                                    style="color: var(--success); font-size: 0.85rem; display: block; margin-top: 0.5rem;">
                                    <i class="fas fa-phone"></i> <?php echo $visite['client_tel']; ?>
                                </a>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>

                    <a href="../visites/index.php"
                        style="color: var(--primary-color); display: block; text-align: center; margin-top: 1rem;">
                        Voir toutes les visites →
                    </a>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 2rem;">
                        <i class="fas fa-calendar-times"
                            style="font-size: 2rem; display: block; margin-bottom: 0.5rem; opacity: 0.3;"></i>
                        Aucune visite planifiée
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>