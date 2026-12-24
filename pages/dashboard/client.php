<?php
$page_title = "Mon Tableau de Bord";
require_once '../../includes/header.php';

if (!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Initialisation des variables pour éviter les erreurs
$mes_biens = [];
$mes_visites = [];
$messages = [];
$stats = [
    'total_favoris' => 0,
    'messages_non_lus' => 0,
    'visites_planifiees' => 0,
    'mes_biens' => 0
];

// Statistiques
try {
    $stats_query = "SELECT 
        (SELECT COUNT(*) FROM Favoris WHERE id_utilisateur = :user_id1) as total_favoris,
        (SELECT COUNT(*) FROM Message WHERE id_destinataire = :user_id2 AND lu = 0) as messages_non_lus,
        (SELECT COUNT(*) FROM Visite WHERE id_client = :user_id3 AND statut = 'planifiée') as visites_planifiees,
        (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = :user_id4) as mes_biens";
    $stmt_stats = $db->prepare($stats_query);
    $stmt_stats->bindParam(':user_id1', $user_id);
    $stmt_stats->bindParam(':user_id2', $user_id);
    $stmt_stats->bindParam(':user_id3', $user_id);
    $stmt_stats->bindParam(':user_id4', $user_id);
    $stmt_stats->execute();
    $stats_data = $stmt_stats->fetch();

    if ($stats_data) {
        $stats = array_merge($stats, $stats_data);
    }
} catch (Exception $e) {
    error_log("Erreur statistiques: " . $e->getMessage());
}

// Mes biens publiés - CORRIGÉ
try {
    $query_biens = "SELECT 
        b.id_bien,
        b.titre,
        b.prix,
        b.statut,
        b.vue_count,
        b.date_creation,
        t.nom_type,
        ANY_VALUE(m.url_media) as url_media,
        COUNT(DISTINCT f.id_favori) as nb_favoris,
        COUNT(DISTINCT v.id_visite) as nb_visites
        FROM Bien b
        LEFT JOIN Type t ON b.id_type = t.id_type
        LEFT JOIN (
            SELECT id_bien, url_media 
            FROM Media 
            WHERE is_principal = 1
        ) m ON b.id_bien = m.id_bien
        LEFT JOIN Favoris f ON b.id_bien = f.id_bien
        LEFT JOIN Visite v ON b.id_bien = v.id_bien
        WHERE b.id_utilisateur = :user_id
        GROUP BY b.id_bien
        ORDER BY b.date_creation DESC
        LIMIT 5";

    $stmt_biens = $db->prepare($query_biens);
    $stmt_biens->bindParam(':user_id', $user_id);
    $stmt_biens->execute();
    $mes_biens = $stmt_biens->fetchAll();

} catch (Exception $e) {
    error_log("Erreur mes biens: " . $e->getMessage());
    $mes_biens = [];
}

// Mes visites planifiées
try {
    $query_visites = "SELECT v.*, b.titre as bien_titre, b.id_bien, 
                      q.nom_quartier, co.nom_commune,
                      u.prenom as agent_prenom, u.nom as agent_nom, u.num_telephone
                      FROM Visite v
                      JOIN Bien b ON v.id_bien = b.id_bien
                      LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                      LEFT JOIN Commune co ON q.id_commune = co.id_commune
                      LEFT JOIN Utilisateur u ON v.id_agent = u.id_utilisateur
                      WHERE v.id_client = :user_id AND v.statut = 'planifiée'
                      ORDER BY v.date_visite ASC
                      LIMIT 5";
    $stmt_visites = $db->prepare($query_visites);
    $stmt_visites->bindParam(':user_id', $user_id);
    $stmt_visites->execute();
    $mes_visites = $stmt_visites->fetchAll();
} catch (Exception $e) {
    error_log("Erreur visites: " . $e->getMessage());
    $mes_visites = [];
}

// Messages récents
try {
    $query_messages = "SELECT m.*, u.prenom, u.nom, b.titre as bien_titre
                       FROM Message m
                       JOIN Utilisateur u ON m.id_expediteur = u.id_utilisateur
                       LEFT JOIN Bien b ON m.id_bien = b.id_bien
                       WHERE m.id_destinataire = :user_id
                       ORDER BY m.date_envoi DESC
                       LIMIT 5";
    $stmt_messages = $db->prepare($query_messages);
    $stmt_messages->bindParam(':user_id', $user_id);
    $stmt_messages->execute();
    $messages = $stmt_messages->fetchAll();
} catch (Exception $e) {
    error_log("Erreur messages: " . $e->getMessage());
    $messages = [];
}
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <!-- En-tête -->
    <div class=""></div>
    <div style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%); 
                color: white; padding: 2rem; border-radius: 12px; margin-bottom: 2rem;">
        <h1 style="margin-bottom: 0.5rem;">
            <i class="fas fa-user-circle"></i> Bienvenue, <?php echo e($_SESSION['prenom']); ?> !
        </h1>
        <p style="opacity: 0.9;">Gérez vos biens, favoris et visites depuis votre tableau de bord</p>
    </div>

    <!-- Statistiques -->
    <div
        style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Mes Biens</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo $stats['mes_biens']; ?></h2>
                </div>
                <i class="fas fa-home" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
            <a href="../biens/publier.php"
                style="color: var(--primary-color); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-plus"></i> Publier un bien
            </a>
            <a href="../biens/mes-biens.php"
                style="color: var(--primary-color); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-edit"></i> Modifier un bien
            </a>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Favoris</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo $stats['total_favoris']; ?></h2>
                </div>
                <i class="fas fa-heart" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
            <a href="../favoris/index.php"
                style="color: var(--danger); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-arrow-right"></i> Voir mes favoris
            </a>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Messages</p>
                    <h2 style="font-size: 2rem; color: var(--info);"><?php echo $stats['messages_non_lus']; ?></h2>
                </div>
                <i class="fas fa-envelope" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
            </div>
            <a href="../messages/index.php"
                style="color: var(--info); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-arrow-right"></i> Voir les messages
            </a>
        </div>

        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Visites</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['visites_planifiees']; ?></h2>
                </div>
                <i class="fas fa-calendar-check" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
            <a href="../visites/index.php"
                style="color: var(--success); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-arrow-right"></i> Gérer les visites
            </a>
        </div>
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Profil</p>
                </div>
                <i class="fas fa-user" style="font-size: 3rem; color: var(--primary); opacity: 0.2;"></i>
            </div>
            <a href="../profil/index.php"
                style="color: var(--primary); font-size: 0.9rem; margin-top: 1rem; display: inline-block;">
                <i class="fas fa-edit"></i> Edit mon profil
            </a>
        </div>
    </div>

    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem;">
        <!-- Mes Biens -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-home"></i> Mes Biens Publiés
            </h2>

            <?php if (is_array($mes_biens) && count($mes_biens) > 0): ?>
                <?php foreach ($mes_biens as $bien): ?>
                    <div
                        style="display: flex; gap: 1rem; padding: 1rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                        <img src="<?php echo !empty($bien['url_media']) ? '../../' . htmlspecialchars($bien['url_media']) : '../../assets/images/placeholder.jpg'; ?>"
                            alt="<?php echo e($bien['titre']); ?>"
                            style="width: 100px; height: 80px; object-fit: cover; border-radius: 8px;">
                        <div style="flex: 1;">
                            <h4 style="margin-bottom: 0.5rem;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>"
                                    style="color: var(--text-dark);">
                                    <?php echo e($bien['titre']); ?>
                                </a>
                            </h4>
                            <p style="color: var(--primary-color); font-weight: bold; margin-bottom: 0.5rem;">
                                <?php echo formatPrice($bien['prix']); ?>
                            </p>
                            <div style="display: flex; gap: 1rem; font-size: 0.85rem; color: var(--text-light);">
                                <span><i class="fas fa-heart"></i> <?php echo $bien['nb_favoris']; ?> favoris</span>
                                <span><i class="fas fa-eye"></i> <?php echo $bien['vue_count']; ?> vues</span>
                                <span><i class="fas fa-calendar"></i> <?php echo $bien['nb_visites']; ?> visites</span>
                            </div>
                        </div>
                        <span style="padding: 0.25rem 0.75rem; border-radius: 20px; height: fit-content;
                                     background: <?php echo $bien['statut'] == 'disponible' ? 'var(--success)' : 'var(--text-light)'; ?>; 
                                     color: white; font-size: 0.8rem;">
                            <?php echo ucfirst($bien['statut']); ?>
                        </span>
                    </div>
                <?php endforeach; ?>

                <?php if ($stats['mes_biens'] > 5): ?>
                    <a href="../biens/mes-biens.php"
                        style="color: var(--primary-color); display: block; text-align: center; margin-top: 1rem;">
                        Voir tous mes biens →
                    </a>
                <?php endif; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 2rem; color: var(--text-light);">
                    <i class="fas fa-home" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                    <p>Vous n'avez pas encore publié de bien</p>
                    <a href="../biens/publier.php" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-plus"></i> Publier mon premier bien
                    </a>
                </div>
            <?php endif; ?>
        </div>

        <!-- Visites Planifiées -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-calendar-check"></i> Visites Planifiées
            </h2>

            <?php if (is_array($mes_visites) && count($mes_visites) > 0): ?>
                <?php foreach ($mes_visites as $visite): ?>
                    <div
                        style="padding: 1rem; border-left: 4px solid var(--success); background: var(--bg-light); border-radius: 8px; margin-bottom: 1rem;">
                        <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 0.5rem;">
                            <h4 style="color: var(--text-dark);">
                                <a href="../biens/detail.php?id=<?php echo $visite['id_bien']; ?>">
                                    <?php echo e($visite['bien_titre']); ?>
                                </a>
                            </h4>
                            <span
                                style="background: var(--success); color: white; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.75rem;">
                                <?php echo ucfirst($visite['statut']); ?>
                            </span>
                        </div>
                        <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.5rem;">
                            <i class="fas fa-map-marker-alt"></i>
                            <?php echo e($visite['nom_quartier'] . ', ' . $visite['nom_commune']); ?>
                        </p>
                        <p style="color: var(--primary-color); font-weight: bold; margin-bottom: 0.5rem;">
                            <i class="fas fa-calendar"></i> <?php echo formatDateTime($visite['date_visite']); ?>
                        </p>
                        <?php if (!empty($visite['agent_prenom'])): ?>
                            <p style="font-size: 0.85rem; color: var(--text-light);">
                                <i class="fas fa-user-tie"></i> Agent:
                                <?php echo e($visite['agent_prenom'] . ' ' . $visite['agent_nom']); ?>
                            </p>
                        <?php endif; ?>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div style="text-align: center; padding: 2rem; color: var(--text-light);">
                    <i class="fas fa-calendar-times" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                    <p>Aucune visite planifiée</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Messages Récents -->
    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-top: 2rem;">
        <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
            <i class="fas fa-envelope"></i> Messages Récents
        </h2>

        <?php if (is_array($messages) && count($messages) > 0): ?>
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--bg-light); border-bottom: 2px solid var(--border-color);">
                            <th style="padding: 1rem; text-align: left;">De</th>
                            <th style="padding: 1rem; text-align: left;">Sujet</th>
                            <th style="padding: 1rem; text-align: left;">Bien</th>
                            <th style="padding: 1rem; text-align: left;">Date</th>
                            <th style="padding: 1rem; text-align: center;">Statut</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($messages as $msg): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="padding: 1rem;">
                                    <strong><?php echo e($msg['prenom'] . ' ' . $msg['nom']); ?></strong>
                                </td>
                                <td style="padding: 1rem;">
                                    <a href="../messages/index.php?view=<?php echo $msg['id_message']; ?>"
                                        style="color: var(--text-dark);">
                                        <?php echo e($msg['objet'] ?: 'Sans objet'); ?>
                                    </a>
                                </td>
                                <td style="padding: 1rem; color: var(--text-light); font-size: 0.9rem;">
                                    <?php echo !empty($msg['bien_titre']) ? e($msg['bien_titre']) : '-'; ?>
                                </td>
                                <td style="padding: 1rem; color: var(--text-light); font-size: 0.9rem;">
                                    <?php echo timeAgo($msg['date_envoi']); ?>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <?php if (!$msg['lu']): ?>
                                        <span
                                            style="background: var(--info); color: white; padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem;">
                                            Nouveau
                                        </span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>

            <a href="../messages/index.php"
                style="color: var(--primary-color); display: block; text-align: center; margin-top: 1rem;">
                Voir tous les messages →
            </a>
        <?php else: ?>
            <div style="text-align: center; padding: 2rem; color: var(--text-light);">
                <i class="fas fa-inbox" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                <p>Aucun message</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>