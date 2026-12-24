<?php
$page_title = "Notifications";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Marquer une notification comme lue
if(isset($_GET['mark_read'])) {
    $notification_id = $_GET['mark_read'];
    // Pour l'instant, on marque les messages comme lus
    $update_query = "UPDATE Message SET lu = 1 WHERE id_message = :msg_id AND id_destinataire = :user_id";
    $stmt_update = $db->prepare($update_query);
    $stmt_update->bindParam(':msg_id', $notification_id);
    $stmt_update->bindParam(':user_id', $user_id);
    $stmt_update->execute();
    
    redirect('/pages/notifications/index.php');
}

// Marquer tout comme lu
if(isset($_GET['mark_all_read'])) {
    $update_all = "UPDATE Message SET lu = 1 WHERE id_destinataire = :user_id";
    $stmt_all = $db->prepare($update_all);
    $stmt_all->bindParam(':user_id', $user_id);
    $stmt_all->execute();
    
    setFlash('success', 'Toutes les notifications marquées comme lues');
    redirect('/pages/notifications/index.php');
}

// Récupérer les notifications (messages non lus + activité récente)
$notifications = [];

// 1. Messages non lus
$query_messages = "SELECT 'message' as type, m.id_message as id, m.date_envoi as date,
                   CONCAT(u.prenom, ' ', u.nom) as auteur, m.objet as titre,
                   LEFT(m.contenu, 100) as description, m.lu, b.titre as bien_titre, m.id_bien
                   FROM Message m
                   JOIN Utilisateur u ON m.id_expediteur = u.id_utilisateur
                   LEFT JOIN Bien b ON m.id_bien = b.id_bien
                   WHERE m.id_destinataire = :user_id1
                   ORDER BY m.date_envoi DESC
                   LIMIT 20";

// 2. Visites planifiées
$query_visites = "SELECT 'visite' as type, v.id_visite as id, v.date_visite as date,
                  CONCAT(u.prenom, ' ', u.nom) as auteur, 
                  CONCAT('Visite planifiée - ', b.titre) as titre,
                  CONCAT('Le ', DATE_FORMAT(v.date_visite, '%d/%m/%Y à %H:%i')) as description,
                  0 as lu, b.titre as bien_titre, v.id_bien
                  FROM Visite v
                  JOIN Bien b ON v.id_bien = b.id_bien
                  JOIN Utilisateur u ON v.id_client = u.id_utilisateur
                  WHERE (v.id_client = :user_id2 OR b.id_utilisateur = :user_id3) 
                  AND v.statut = 'planifiée'
                  AND v.date_visite >= NOW()
                  ORDER BY v.date_visite ASC
                  LIMIT 10";

// 3. Nouveaux favoris sur mes biens (pour agents)
if(hasRole('agent')) {
    $query_favoris = "SELECT 'favori' as type, f.id_favori as id, f.date_ajout as date,
                      CONCAT(u.prenom, ' ', u.nom) as auteur,
                      CONCAT('A ajouté ', b.titre, ' aux favoris') as titre,
                      '' as description, 0 as lu, b.titre as bien_titre, b.id_bien
                      FROM Favoris f
                      JOIN Bien b ON f.id_bien = b.id_bien
                      JOIN Utilisateur u ON f.id_utilisateur = u.id_utilisateur
                      WHERE b.id_utilisateur = :user_id4
                      AND f.date_ajout >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                      ORDER BY f.date_ajout DESC
                      LIMIT 10";
}

// Exécuter et combiner les requêtes
$stmt_msg = $db->prepare($query_messages);
$stmt_msg->bindParam(':user_id1', $user_id);
$stmt_msg->execute();
$notifications = array_merge($notifications, $stmt_msg->fetchAll());

$stmt_vis = $db->prepare($query_visites);
$stmt_vis->bindParam(':user_id2', $user_id);
$stmt_vis->bindParam(':user_id3', $user_id);
$stmt_vis->execute();
$notifications = array_merge($notifications, $stmt_vis->fetchAll());

if(hasRole('agent')) {
    $stmt_fav = $db->prepare($query_favoris);
    $stmt_fav->bindParam(':user_id4', $user_id);
    $stmt_fav->execute();
    $notifications = array_merge($notifications, $stmt_fav->fetchAll());
}

// Trier par date (plus récent en premier)
usort($notifications, function($a, $b) {
    return strtotime($b['date']) - strtotime($a['date']);
});

// Compter les non lus
$nb_non_lus = count(array_filter($notifications, fn($n) => !$n['lu']));
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <h1>
            <i class="fas fa-bell"></i> Notifications
            <?php if($nb_non_lus > 0): ?>
                <span style="background: var(--danger); color: white; padding: 0.25rem 0.75rem; 
                             border-radius: 20px; font-size: 1rem; margin-left: 0.5rem;">
                    <?php echo $nb_non_lus; ?>
                </span>
            <?php endif; ?>
        </h1>
        
        <?php if($nb_non_lus > 0): ?>
            <a href="?mark_all_read" class="btn btn-outline">
                <i class="fas fa-check-double"></i> Tout marquer comme lu
            </a>
        <?php endif; ?>
    </div>
    
    <!-- Statistiques -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Total</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo count($notifications); ?></h2>
                </div>
                <i class="fas fa-bell" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Non Lues</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo $nb_non_lus; ?></h2>
                </div>
                <i class="fas fa-envelope" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Lues</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo count($notifications) - $nb_non_lus; ?></h2>
                </div>
                <i class="fas fa-check" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>
    </div>
    
    <!-- Liste des Notifications -->
    <?php if(count($notifications) > 0): ?>
        <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden;">
            <?php foreach($notifications as $notif): ?>
                <div style="padding: 1.5rem; border-bottom: 1px solid var(--border-color); 
                            background: <?php echo !$notif['lu'] ? '#f8f9fa' : 'white'; ?>; 
                            transition: var(--transition);"
                     onmouseover="this.style.background='#f8f9fa'"
                     onmouseout="this.style.background='<?php echo !$notif['lu'] ? '#f8f9fa' : 'white'; ?>'">
                    
                    <div style="display: flex; gap: 1rem; align-items: start;">
                        <!-- Icône selon le type -->
                        <div style="width: 50px; height: 50px; border-radius: 50%; 
                                    background: <?php 
                                        echo $notif['type'] == 'message' ? 'var(--info)' : 
                                            ($notif['type'] == 'visite' ? 'var(--success)' : 'var(--danger)'); 
                                    ?>; 
                                    color: white; display: flex; align-items: center; justify-content: center; 
                                    font-size: 1.5rem; flex-shrink: 0;">
                            <i class="fas fa-<?php 
                                echo $notif['type'] == 'message' ? 'envelope' : 
                                    ($notif['type'] == 'visite' ? 'calendar' : 'heart'); 
                            ?>"></i>
                        </div>
                        
                        <!-- Contenu -->
                        <div style="flex: 1; min-width: 0;">
                            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 0.5rem;">
                                <div style="flex: 1;">
                                    <strong style="font-size: 1.05rem; display: block; margin-bottom: 0.25rem;">
                                        <?php echo e($notif['titre'] ?: 'Notification'); ?>
                                    </strong>
                                    <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.25rem;">
                                        De: <?php echo e($notif['auteur']); ?>
                                    </p>
                                </div>
                                
                                <div style="text-align: right; flex-shrink: 0; margin-left: 1rem;">
                                    <?php if(!$notif['lu'] && $notif['type'] == 'message'): ?>
                                        <span style="background: var(--danger); color: white; padding: 0.25rem 0.5rem; 
                                                     border-radius: 20px; font-size: 0.75rem; display: inline-block; margin-bottom: 0.5rem;">
                                            <i class="fas fa-circle" style="font-size: 0.5rem;"></i> Nouveau
                                        </span>
                                    <?php endif; ?>
                                    <p style="color: var(--text-light); font-size: 0.85rem;">
                                        <?php echo timeAgo($notif['date']); ?>
                                    </p>
                                </div>
                            </div>
                            
                            <?php if($notif['description']): ?>
                                <p style="color: var(--text-dark); margin-bottom: 0.5rem; font-size: 0.95rem;">
                                    <?php echo e($notif['description']); ?>
                                    <?php if(strlen($notif['description']) > 95): ?>...<?php endif; ?>
                                </p>
                            <?php endif; ?>
                            
                            <?php if($notif['bien_titre']): ?>
                                <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 0.75rem;">
                                    <i class="fas fa-home"></i> <?php echo e($notif['bien_titre']); ?>
                                </p>
                            <?php endif; ?>
                            
                            <!-- Actions selon le type -->
                            <div style="display: flex; gap: 0.5rem; margin-top: 0.75rem;">
                                <?php if($notif['type'] == 'message'): ?>
                                    <a href="../messages/index.php?view=<?php echo $notif['id']; ?>" 
                                       class="btn btn-primary" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                        <i class="fas fa-eye"></i> Lire le message
                                    </a>
                                    <?php if(!$notif['lu']): ?>
                                        <a href="?mark_read=<?php echo $notif['id']; ?>" 
                                           class="btn btn-outline" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                            <i class="fas fa-check"></i> Marquer comme lu
                                        </a>
                                    <?php endif; ?>
                                    
                                <?php elseif($notif['type'] == 'visite'): ?>
                                    <a href="../visites/index.php" 
                                       class="btn btn-success" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                        <i class="fas fa-calendar"></i> Voir les visites
                                    </a>
                                    <a href="../biens/detail.php?id=<?php echo $notif['id_bien']; ?>" 
                                       class="btn btn-outline" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                        <i class="fas fa-home"></i> Voir le bien
                                    </a>
                                    
                                <?php elseif($notif['type'] == 'favori'): ?>
                                    <a href="../biens/detail.php?id=<?php echo $notif['id_bien']; ?>" 
                                       class="btn btn-danger" style="padding: 0.5rem 1rem; font-size: 0.9rem;">
                                        <i class="fas fa-heart"></i> Voir le bien
                                    </a>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div style="background: white; padding: 4rem 2rem; border-radius: 12px; 
                    box-shadow: var(--shadow); text-align: center;">
            <i class="fas fa-bell-slash" style="font-size: 4rem; color: var(--text-light); 
                                                margin-bottom: 1rem; opacity: 0.3;"></i>
            <h3 style="color: var(--text-light); margin-bottom: 1rem;">Aucune notification</h3>
            <p style="color: var(--text-light); margin-bottom: 2rem;">
                Vous êtes à jour ! Aucune notification pour le moment.
            </p>
            <a href="../../index.php" class="btn btn-primary">
                <i class="fas fa-home"></i> Retour à l'accueil
            </a>
        </div>
    <?php endif; ?>
</div>

<?php require_once '../../includes/footer.php'; ?>