<?php
$page_title = "Modération";
require_once '../../includes/header.php';

if(!isLoggedIn() || !hasRole('admin')) {
    setFlash('danger', 'Accès non autorisé');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

// Traitement approbation/rejet avis
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $avis_id = $_POST['avis_id'] ?? 0;
    $action = $_POST['action'] ?? '';
    
    if($action == 'approve') {
        $update_query = "UPDATE Avis SET approuve = 1 WHERE id_avis = :avis_id";
        $stmt = $db->prepare($update_query);
        $stmt->bindParam(':avis_id', $avis_id);
        
        if($stmt->execute()) {
            setFlash('success', 'Avis approuvé');
        }
    } elseif($action == 'reject') {
        $delete_query = "DELETE FROM Avis WHERE id_avis = :avis_id";
        $stmt = $db->prepare($delete_query);
        $stmt->bindParam(':avis_id', $avis_id);
        
        if($stmt->execute()) {
            setFlash('success', 'Avis rejeté et supprimé');
        }
    }
    
    redirect('/pages/admin/moderation.php');
}

// Statistiques de modération
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM Avis WHERE approuve = 0) as avis_en_attente,
    (SELECT COUNT(*) FROM Avis WHERE approuve = 1) as avis_approuves,
    (SELECT COUNT(*) FROM Utilisateur WHERE verified = 0) as users_non_verifies,
    (SELECT COUNT(*) FROM Bien WHERE statut = 'en attente') as biens_en_attente";
$stmt_stats = $db->prepare($stats_query);
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Avis en attente
$avis_query = "SELECT a.*, u.prenom, u.nom, u.email, b.titre as bien_titre, b.id_bien
               FROM Avis a
               JOIN Utilisateur u ON a.id_utilisateur = u.id_utilisateur
               LEFT JOIN Bien b ON a.id_bien = b.id_bien
               WHERE a.approuve = 0
               ORDER BY a.date_avis DESC";
$stmt_avis = $db->prepare($avis_query);
$stmt_avis->execute();
$avis_pending = $stmt_avis->fetchAll();

// Utilisateurs non vérifiés
$users_query = "SELECT u.*, q.nom_quartier, c.nom_commune
                FROM Utilisateur u
                LEFT JOIN Quartier q ON u.id_quartier = q.id_quartier
                LEFT JOIN Commune c ON q.id_commune = c.id_commune
                WHERE u.verified = 0
                ORDER BY u.date_inscription DESC";
$stmt_users = $db->prepare($users_query);
$stmt_users->execute();
$users_pending = $stmt_users->fetchAll();

// Biens en attente
$biens_query = "SELECT b.*, u.prenom, u.nom, t.nom_type, q.nom_quartier
                FROM Bien b
                JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
                LEFT JOIN Type t ON b.id_type = t.id_type
                LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                WHERE b.statut = 'en attente'
                ORDER BY b.date_creation DESC";
$stmt_biens = $db->prepare($biens_query);
$stmt_biens->execute();
$biens_pending = $stmt_biens->fetchAll();

// Avis récemment approuvés
$avis_approved_query = "SELECT a.*, u.prenom, u.nom, b.titre as bien_titre
                        FROM Avis a
                        JOIN Utilisateur u ON a.id_utilisateur = u.id_utilisateur
                        LEFT JOIN Bien b ON a.id_bien = b.id_bien
                        WHERE a.approuve = 1
                        ORDER BY a.date_avis DESC
                        LIMIT 10";
$stmt_approved = $db->prepare($avis_approved_query);
$stmt_approved->execute();
$avis_approved = $stmt_approved->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-shield-alt"></i> Centre de Modération
    </h1>
    
    <!-- Statistiques -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Avis en Attente</p>
                    <h2 style="font-size: 2rem; color: var(--warning);"><?php echo $stats['avis_en_attente']; ?></h2>
                </div>
                <i class="fas fa-star" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Avis Approuvés</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['avis_approuves']; ?></h2>
                </div>
                <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Users Non Vérifiés</p>
                    <h2 style="font-size: 2rem; color: var(--info);"><?php echo $stats['users_non_verifies']; ?></h2>
                </div>
                <i class="fas fa-user-clock" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Biens en Attente</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo $stats['biens_en_attente']; ?></h2>
                </div>
                <i class="fas fa-home" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
    </div>
    
    <!-- Onglets -->
    <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden; margin-bottom: 2rem;">
        <div style="display: flex; border-bottom: 2px solid var(--border-color);">
            <button onclick="showTab('avis')" id="tab-avis" 
                    style="flex: 1; padding: 1rem; border: none; background: var(--warning); 
                           color: white; cursor: pointer; font-weight: 600;">
                <i class="fas fa-star"></i> Avis en Attente (<?php echo count($avis_pending); ?>)
            </button>
            <button onclick="showTab('users')" id="tab-users"
                    style="flex: 1; padding: 1rem; border: none; background: white; 
                           color: var(--text-dark); cursor: pointer;">
                <i class="fas fa-user-check"></i> Utilisateurs (<?php echo count($users_pending); ?>)
            </button>
            <button onclick="showTab('biens')" id="tab-biens"
                    style="flex: 1; padding: 1rem; border: none; background: white; 
                           color: var(--text-dark); cursor: pointer;">
                <i class="fas fa-home"></i> Biens (<?php echo count($biens_pending); ?>)
            </button>
            <button onclick="showTab('approuves')" id="tab-approuves"
                    style="flex: 1; padding: 1rem; border: none; background: white; 
                           color: var(--text-dark); cursor: pointer;">
                <i class="fas fa-check-double"></i> Avis Approuvés
            </button>
        </div>
        
        <div style="padding: 2rem;">
            <!-- TAB: Avis en Attente -->
            <div id="content-avis">
                <h2 style="margin-bottom: 1.5rem; color: var(--warning);">
                    <i class="fas fa-star"></i> Avis en Attente de Modération
                </h2>
                
                <?php if(count($avis_pending) > 0): ?>
                    <?php foreach($avis_pending as $avis): ?>
                        <div style="padding: 1.5rem; border: 2px solid var(--warning); border-radius: 8px; margin-bottom: 1rem; background: #fff9e6;">
                            <div style="display: flex; justify-content: space-between; margin-bottom: 1rem;">
                                <div>
                                    <strong style="font-size: 1.1rem;">
                                        <?php echo e($avis['prenom'] . ' ' . $avis['nom']); ?>
                                    </strong>
                                    <div style="margin-top: 0.5rem;">
                                        <?php for($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star" style="color: <?php echo $i <= $avis['note'] ? 'var(--secondary-color)' : 'var(--border-color)'; ?>;"></i>
                                        <?php endfor; ?>
                                        <span style="color: var(--text-light); margin-left: 0.5rem;">
                                            <?php echo $avis['note']; ?>/5
                                        </span>
                                    </div>
                                </div>
                                <span style="color: var(--text-light); font-size: 0.9rem;">
                                    <?php echo timeAgo($avis['date_avis']); ?>
                                </span>
                            </div>
                            
                            <?php if($avis['bien_titre']): ?>
                                <p style="margin-bottom: 0.5rem;">
                                    <strong>Bien:</strong> 
                                    <a href="../biens/detail.php?id=<?php echo $avis['id_bien']; ?>" target="_blank" style="color: var(--primary-color);">
                                        <?php echo e($avis['bien_titre']); ?>
                                        <i class="fas fa-external-link-alt" style="font-size: 0.8rem;"></i>
                                    </a>
                                </p>
                            <?php endif; ?>
                            
                            <p style="margin-bottom: 0.5rem;">
                                <strong>Email:</strong> <?php echo e($avis['email']); ?>
                            </p>
                            
                            <div style="background: white; padding: 1rem; border-radius: 8px; margin: 1rem 0;">
                                <p style="white-space: pre-line;"><?php echo e($avis['commentaire']); ?></p>
                            </div>
                            
                            <div style="display: flex; gap: 0.5rem;">
                                <form method="POST" action="" style="display: inline;">
                                    <input type="hidden" name="avis_id" value="<?php echo $avis['id_avis']; ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="btn btn-success">
                                        <i class="fas fa-check"></i> Approuver
                                    </button>
                                </form>
                                
                                <form method="POST" action="" style="display: inline;">
                                    <input type="hidden" name="avis_id" value="<?php echo $avis['id_avis']; ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-danger"
                                            onclick="return confirm('Êtes-vous sûr de vouloir rejeter et supprimer cet avis ?')">
                                        <i class="fas fa-times"></i> Rejeter
                                    </button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        <i class="fas fa-check-circle" style="font-size: 3rem; display: block; margin-bottom: 1rem; opacity: 0.3;"></i>
                        Aucun avis en attente de modération
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- TAB: Utilisateurs -->
            <div id="content-users" style="display: none;">
                <h2 style="margin-bottom: 1.5rem; color: var(--info);">
                    <i class="fas fa-user-check"></i> Utilisateurs Non Vérifiés
                </h2>
                
                <?php if(count($users_pending) > 0): ?>
                    <div style="overflow-x: auto;">
                        <table style="width: 100%; border-collapse: collapse;">
                            <thead>
                                <tr style="background: var(--bg-light); border-bottom: 2px solid var(--border-color);">
                                    <th style="padding: 1rem; text-align: left;">Utilisateur</th>
                                    <th style="padding: 1rem; text-align: left;">Email</th>
                                    <th style="padding: 1rem; text-align: left;">Rôle</th>
                                    <th style="padding: 1rem; text-align: left;">Localisation</th>
                                    <th style="padding: 1rem; text-align: left;">Inscription</th>
                                    <th style="padding: 1rem; text-align: center;">Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach($users_pending as $user): ?>
                                    <tr style="border-bottom: 1px solid var(--border-color);">
                                        <td style="padding: 1rem;">
                                            <strong><?php echo e($user['prenom'] . ' ' . $user['nom']); ?></strong>
                                        </td>
                                        <td style="padding: 1rem;">
                                            <?php echo e($user['email']); ?>
                                        </td>
                                        <td style="padding: 1rem;">
                                            <span style="background: var(--bg-light); padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.85rem;">
                                                <?php echo ucfirst($user['role']); ?>
                                            </span>
                                        </td>
                                        <td style="padding: 1rem; color: var(--text-light); font-size: 0.9rem;">
                                            <?php echo e($user['nom_quartier'] ? $user['nom_quartier'] . ', ' . $user['nom_commune'] : 'Non renseignée'); ?>
                                        </td>
                                        <td style="padding: 1rem; color: var(--text-light); font-size: 0.9rem;">
                                            <?php echo timeAgo($user['date_inscription']); ?>
                                        </td>
                                        <td style="padding: 1rem; text-align: center;">
                                            <button class="btn btn-success" style="padding: 0.5rem 1rem; font-size: 0.85rem;">
                                                <i class="fas fa-check"></i> Vérifier
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Tous les utilisateurs sont vérifiés
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- TAB: Biens -->
            <div id="content-biens" style="display: none;">
                <h2 style="margin-bottom: 1.5rem; color: var(--danger);">
                    <i class="fas fa-home"></i> Biens en Attente
                </h2>
                
                <?php if(count($biens_pending) > 0): ?>
                    <?php foreach($biens_pending as $bien): ?>
                        <div style="padding: 1.5rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                            <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 1rem;">
                                <div>
                                    <h3 style="margin-bottom: 0.5rem;">
                                        <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>" target="_blank">
                                            <?php echo e($bien['titre']); ?>
                                        </a>
                                    </h3>
                                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">
                                        Par: <?php echo e($bien['prenom'] . ' ' . $bien['nom']); ?>
                                    </p>
                                </div>
                                <span style="background: var(--warning); color: white; padding: 0.5rem 1rem; border-radius: 20px; font-size: 0.9rem;">
                                    En attente
                                </span>
                            </div>
                            
                            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem; margin-bottom: 1rem;">
                                <div>
                                    <strong>Type:</strong> <?php echo e($bien['nom_type']); ?>
                                </div>
                                <div>
                                    <strong>Prix:</strong> <?php echo formatPrice($bien['prix']); ?>
                                </div>
                                <div>
                                    <strong>Localisation:</strong> <?php echo e($bien['nom_quartier']); ?>
                                </div>
                            </div>
                            
                            <div style="display: flex; gap: 0.5rem;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>" 
                                   class="btn btn-primary" target="_blank">
                                    <i class="fas fa-eye"></i> Voir
                                </a>
                                <button class="btn btn-success">
                                    <i class="fas fa-check"></i> Approuver
                                </button>
                                <button class="btn btn-danger">
                                    <i class="fas fa-times"></i> Rejeter
                                </button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Aucun bien en attente
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- TAB: Avis Approuvés -->
            <div id="content-approuves" style="display: none;">
                <h2 style="margin-bottom: 1.5rem; color: var(--success);">
                    <i class="fas fa-check-double"></i> Avis Récemment Approuvés
                </h2>
                
                <?php if(count($avis_approved) > 0): ?>
                    <?php foreach($avis_approved as $avis): ?>
                        <div style="padding: 1rem; border: 1px solid var(--border-color); border-radius: 8px; margin-bottom: 1rem;">
                            <div style="display: flex; justify-content: space-between;">
                                <div>
                                    <strong><?php echo e($avis['prenom'] . ' ' . $avis['nom']); ?></strong>
                                    <div style="margin-top: 0.25rem;">
                                        <?php for($i = 1; $i <= 5; $i++): ?>
                                            <i class="fas fa-star" style="color: <?php echo $i <= $avis['note'] ? 'var(--secondary-color)' : 'var(--border-color)'; ?>; font-size: 0.9rem;"></i>
                                        <?php endfor; ?>
                                    </div>
                                    <?php if($avis['bien_titre']): ?>
                                        <p style="color: var(--text-light); font-size: 0.9rem; margin-top: 0.25rem;">
                                            <?php echo e($avis['bien_titre']); ?>
                                        </p>
                                    <?php endif; ?>
                                </div>
                                <span style="color: var(--text-light); font-size: 0.85rem;">
                                    <?php echo timeAgo($avis['date_avis']); ?>
                                </span>
                            </div>
                            <p style="margin-top: 0.5rem; font-size: 0.95rem;">
                                <?php echo e($avis['commentaire']); ?>
                            </p>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p style="text-align: center; color: var(--text-light); padding: 3rem;">
                        Aucun avis approuvé récemment
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script>
function showTab(tabName) {
    // Cacher tous les contenus
    document.getElementById('content-avis').style.display = 'none';
    document.getElementById('content-users').style.display = 'none';
    document.getElementById('content-biens').style.display = 'none';
    document.getElementById('content-approuves').style.display = 'none';
    
    // Réinitialiser les styles des onglets
    document.getElementById('tab-avis').style.background = 'white';
    document.getElementById('tab-avis').style.color = 'var(--text-dark)';
    document.getElementById('tab-users').style.background = 'white';
    document.getElementById('tab-users').style.color = 'var(--text-dark)';
    document.getElementById('tab-biens').style.background = 'white';
    document.getElementById('tab-biens').style.color = 'var(--text-dark)';
    document.getElementById('tab-approuves').style.background = 'white';
    document.getElementById('tab-approuves').style.color = 'var(--text-dark)';
    
    // Afficher le contenu sélectionné
    document.getElementById('content-' + tabName).style.display = 'block';
    
    // Activer l'onglet
    const colors = {
        'avis': 'var(--warning)',
        'users': 'var(--info)',
        'biens': 'var(--danger)',
        'approuves': 'var(--success)'
    };
    
    document.getElementById('tab-' + tabName).style.background = colors[tabName];
    document.getElementById('tab-' + tabName).style.color = 'white';
}
</script>

<?php require_once '../../includes/footer.php'; ?>