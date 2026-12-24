<?php
$page_title = "Gestion des Utilisateurs";
require_once '../../includes/header.php';

if(!isLoggedIn() || !hasRole('admin')) {
    setFlash('danger', 'Accès non autorisé');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

// Traitement des actions
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';
    $user_id = $_POST['user_id'] ?? 0;
    
    switch($action) {
        case 'verify':
            $update = "UPDATE Utilisateur SET verified = 1 WHERE id_utilisateur = :user_id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':user_id', $user_id);
            if($stmt->execute()) {
                setFlash('success', 'Utilisateur vérifié avec succès');
            }
            break;
            
        case 'unverify':
            $update = "UPDATE Utilisateur SET verified = 0 WHERE id_utilisateur = :user_id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':user_id', $user_id);
            if($stmt->execute()) {
                setFlash('success', 'Vérification retirée');
            }
            break;
            
        case 'activate':
            $update = "UPDATE Utilisateur SET actif = 1 WHERE id_utilisateur = :user_id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':user_id', $user_id);
            if($stmt->execute()) {
                setFlash('success', 'Compte activé');
            }
            break;
            
        case 'deactivate':
            $update = "UPDATE Utilisateur SET actif = 0 WHERE id_utilisateur = :user_id";
            $stmt = $db->prepare($update);
            $stmt->bindParam(':user_id', $user_id);
            if($stmt->execute()) {
                setFlash('warning', 'Compte désactivé');
            }
            break;
            
        case 'change_role':
            $new_role = $_POST['new_role'] ?? '';
            if(in_array($new_role, ['client', 'agent', 'admin'])) {
                $update = "UPDATE Utilisateur SET role = :role WHERE id_utilisateur = :user_id";
                $stmt = $db->prepare($update);
                $stmt->bindParam(':role', $new_role);
                $stmt->bindParam(':user_id', $user_id);
                if($stmt->execute()) {
                    setFlash('success', 'Rôle modifié avec succès');
                }
            }
            break;
            
        case 'delete':
            if($user_id != $_SESSION['user_id']) { // Ne pas se supprimer soi-même
                $delete = "DELETE FROM Utilisateur WHERE id_utilisateur = :user_id";
                $stmt = $db->prepare($delete);
                $stmt->bindParam(':user_id', $user_id);
                if($stmt->execute()) {
                    setFlash('success', 'Utilisateur supprimé');
                } else {
                    setFlash('danger', 'Erreur lors de la suppression');
                }
            } else {
                setFlash('danger', 'Vous ne pouvez pas supprimer votre propre compte');
            }
            break;
    }
    
    // Rediriger vers la même page avec les mêmes paramètres de pagination
    $page = $_POST['current_page'] ?? 1;
    $redirect_params = $_GET;
    $redirect_params['page'] = $page;
    redirect('./user.php?' . http_build_query($redirect_params));
}

// Paramètres de pagination
$users_per_page = 3;
$current_page = $_GET['page'] ?? 1;
$current_page = max(1, (int)$current_page);
$offset = ($current_page - 1) * $users_per_page;

// Filtres
$role_filter = $_GET['role'] ?? '';
$statut_filter = $_GET['statut'] ?? '';
$search = $_GET['search'] ?? '';

// Statistiques (restent les mêmes, pas de pagination)
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN role = 'client' THEN 1 ELSE 0 END) as clients,
    SUM(CASE WHEN role = 'agent' THEN 1 ELSE 0 END) as agents,
    SUM(CASE WHEN role = 'admin' THEN 1 ELSE 0 END) as admins,
    SUM(CASE WHEN verified = 1 THEN 1 ELSE 0 END) as verifies,
    SUM(CASE WHEN actif = 1 THEN 1 ELSE 0 END) as actifs
    FROM Utilisateur";
$stmt_stats = $db->prepare($stats_query);
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Construction de la requête pour compter le total
$query_count = "SELECT COUNT(*) as total
                FROM Utilisateur u
                LEFT JOIN Quartier q ON u.id_quartier = q.id_quartier
                LEFT JOIN Commune c ON q.id_commune = c.id_commune
                WHERE 1=1";

$params = [];

if($role_filter) {
    $query_count .= " AND u.role = :role";
    $params[':role'] = $role_filter;
}

if($statut_filter) {
    if($statut_filter == 'verifie') {
        $query_count .= " AND u.verified = 1";
    } elseif($statut_filter == 'non_verifie') {
        $query_count .= " AND u.verified = 0";
    } elseif($statut_filter == 'actif') {
        $query_count .= " AND u.actif = 1";
    } elseif($statut_filter == 'inactif') {
        $query_count .= " AND u.actif = 0";
    }
}

if($search) {
    $query_count .= " AND (u.nom LIKE :search OR u.prenom LIKE :search OR u.email LIKE :search)";
    $params[':search'] = "%$search%";
}

// Compter le total des utilisateurs
$stmt_count = $db->prepare($query_count);
foreach($params as $key => $value) {
    $stmt_count->bindValue($key, $value);
}
$stmt_count->execute();
$total_users = $stmt_count->fetch()['total'];
$total_pages = ceil($total_users / $users_per_page);

// Récupérer les utilisateurs avec pagination
$query = "SELECT u.*, q.nom_quartier, c.nom_commune, p.nom_province,
                 (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = u.id_utilisateur) as nb_biens,
                 (SELECT COUNT(*) FROM Message WHERE id_expediteur = u.id_utilisateur) as nb_messages,
                 (SELECT COUNT(*) FROM Visite WHERE id_client = u.id_utilisateur) as nb_visites
          FROM Utilisateur u
          LEFT JOIN Quartier q ON u.id_quartier = q.id_quartier
          LEFT JOIN Commune c ON q.id_commune = c.id_commune
          LEFT JOIN Province p ON c.id_province = p.id_province
          WHERE 1=1";

// Ajouter les conditions WHERE (mêmes que pour le comptage)
if($role_filter) {
    $query .= " AND u.role = :role";
}

if($statut_filter) {
    if($statut_filter == 'verifie') {
        $query .= " AND u.verified = 1";
    } elseif($statut_filter == 'non_verifie') {
        $query .= " AND u.verified = 0";
    } elseif($statut_filter == 'actif') {
        $query .= " AND u.actif = 1";
    } elseif($statut_filter == 'inactif') {
        $query .= " AND u.actif = 0";
    }
}

if($search) {
    $query .= " AND (u.nom LIKE :search OR u.prenom LIKE :search OR u.email LIKE :search)";
}

$query .= " ORDER BY u.date_inscription DESC LIMIT :limit OFFSET :offset";

// Exécuter la requête paginée
$stmt = $db->prepare($query);

// Ajouter les paramètres de filtres
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

// Ajouter les paramètres de pagination
$stmt->bindValue(':limit', $users_per_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$utilisateurs = $stmt->fetchAll();

// Calculer la plage d'affichage
$debut = ($current_page - 1) * $users_per_page + 1;
$fin = min($current_page * $users_per_page, $total_users);
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-users-cog"></i> Gestion des Utilisateurs
    </h1>
    
    <!-- Statistiques -->
    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Total</p>
                    <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo $stats['total']; ?></h2>
                </div>
                <i class="fas fa-users" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Clients</p>
                    <h2 style="font-size: 2rem; color: var(--info);"><?php echo $stats['clients']; ?></h2>
                </div>
                <i class="fas fa-user" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Agents</p>
                    <h2 style="font-size: 2rem; color: var(--warning);"><?php echo $stats['agents']; ?></h2>
                </div>
                <i class="fas fa-user-tie" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Admins</p>
                    <h2 style="font-size: 2rem; color: var(--danger);"><?php echo $stats['admins']; ?></h2>
                </div>
                <i class="fas fa-user-shield" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Vérifiés</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['verifies']; ?></h2>
                </div>
                <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>
        
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
            <div style="display: flex; justify-content: space-between; align-items: center;">
                <div>
                    <p style="color: var(--text-light); margin-bottom: 0.5rem;">Actifs</p>
                    <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['actifs']; ?></h2>
                </div>
                <i class="fas fa-toggle-on" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
            </div>
        </div>
    </div>
    
    <!-- Filtres et Recherche -->
    <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
        <form method="GET" action="" style="display: grid; grid-template-columns: 2fr 1fr 1fr auto auto; gap: 1rem; align-items: end;">
            <!-- Conserver la page dans les paramètres du formulaire -->
            <input type="hidden" name="page" value="1">
            
            <div class="form-group" style="margin: 0;">
                <label for="search">Rechercher</label>
                <input type="text" name="search" id="search" class="form-control" 
                       placeholder="Nom, prénom, email..." value="<?php echo e($search); ?>">
            </div>
            
            <div class="form-group" style="margin: 0;">
                <label for="role">Rôle</label>
                <select name="role" id="role" class="form-control">
                    <option value="">Tous</option>
                    <option value="client" <?php echo $role_filter == 'client' ? 'selected' : ''; ?>>Client</option>
                    <option value="agent" <?php echo $role_filter == 'agent' ? 'selected' : ''; ?>>Agent</option>
                    <option value="admin" <?php echo $role_filter == 'admin' ? 'selected' : ''; ?>>Admin</option>
                </select>
            </div>
            
            <div class="form-group" style="margin: 0;">
                <label for="statut">Statut</label>
                <select name="statut" id="statut" class="form-control">
                    <option value="">Tous</option>
                    <option value="verifie" <?php echo $statut_filter == 'verifie' ? 'selected' : ''; ?>>Vérifié</option>
                    <option value="non_verifie" <?php echo $statut_filter == 'non_verifie' ? 'selected' : ''; ?>>Non vérifié</option>
                    <option value="actif" <?php echo $statut_filter == 'actif' ? 'selected' : ''; ?>>Actif</option>
                    <option value="inactif" <?php echo $statut_filter == 'inactif' ? 'selected' : ''; ?>>Inactif</option>
                </select>
            </div>
            
            <button type="submit" class="btn btn-primary">
                <i class="fas fa-search"></i> Filtrer
            </button>
            
            <a href="user.php" class="btn btn-outline">
                <i class="fas fa-redo"></i> Réinitialiser
            </a>
        </form>
        
        <!-- Affichage de la pagination -->
        <?php if($total_users > 0): ?>
            <div style="margin-top: 1rem; padding-top: 1rem; border-top: 1px solid var(--border-color); font-size: 0.9rem; color: var(--text-light);">
                Affichage de <?php echo $debut; ?> à <?php echo $fin; ?> sur <?php echo $total_users; ?> utilisateur(s)
            </div>
        <?php endif; ?>
    </div>
    
    <!-- Liste des Utilisateurs -->
    <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden;">
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--primary-color); color: white;">
                        <th style="padding: 1rem; text-align: left;">Utilisateur</th>
                        <th style="padding: 1rem; text-align: left;">Contact</th>
                        <th style="padding: 1rem; text-align: center;">Rôle</th>
                        <th style="padding: 1rem; text-align: center;">Statuts</th>
                        <th style="padding: 1rem; text-align: center;">Activité</th>
                        <th style="padding: 1rem; text-align: left;">Inscription</th>
                        <th style="padding: 1rem; text-align: center;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach($utilisateurs as $user): ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 1rem;">
                                <div style="display: flex; gap: 1rem; align-items: center;">
                                    <div style="width: 50px; height: 50px; border-radius: 50%; background: var(--primary-color); 
                                                color: white; display: flex; align-items: center; justify-content: center; 
                                                font-weight: bold; font-size: 1.2rem;">
                                        <?php echo getInitials($user['nom'], $user['prenom']); ?>
                                    </div>
                                    <div>
                                        <strong style="display: block;">
                                            <?php echo e($user['prenom'] . ' ' . $user['nom']); ?>
                                        </strong>
                                        <small style="color: var(--text-light);">ID: <?php echo $user['id_utilisateur']; ?></small>
                                    </div>
                                </div>
                            </td>
                            <td style="padding: 1rem;">
                                <div style="font-size: 0.9rem;">
                                    <div style="margin-bottom: 0.25rem;">
                                        <i class="fas fa-envelope" style="color: var(--primary-color);"></i>
                                        <?php echo e($user['email']); ?>
                                    </div>
                                    <?php if($user['num_telephone']): ?>
                                        <div>
                                            <i class="fas fa-phone" style="color: var(--success);"></i>
                                            <?php echo e($user['num_telephone']); ?>
                                        </div>
                                    <?php endif; ?>
                                    <?php if($user['nom_commune']): ?>
                                        <div style="color: var(--text-light); font-size: 0.85rem;">
                                            <i class="fas fa-map-marker-alt"></i>
                                            <?php echo e($user['nom_quartier'] . ', ' . $user['nom_commune']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 1rem; text-align: center;">
                                <form method="POST" action="" style="display: inline;">
                                    <input type="hidden" name="user_id" value="<?php echo $user['id_utilisateur']; ?>">
                                    <input type="hidden" name="action" value="change_role">
                                    <input type="hidden" name="current_page" value="<?php echo $current_page; ?>">
                                    <select name="new_role" class="form-control" style="width: 120px; padding: 0.5rem; font-size: 0.85rem;"
                                            onchange="if(confirm('Changer le rôle de cet utilisateur ?')) this.form.submit();">
                                        <option value="client" <?php echo $user['role'] == 'client' ? 'selected' : ''; ?>>Client</option>
                                        <option value="agent" <?php echo $user['role'] == 'agent' ? 'selected' : ''; ?>>Agent</option>
                                        <option value="admin" <?php echo $user['role'] == 'admin' ? 'selected' : ''; ?>>Admin</option>
                                    </select>
                                </form>
                            </td>
                            <td style="padding: 1rem; text-align: center;">
                                <div style="display: flex; flex-direction: column; gap: 0.5rem; align-items: center;">
                                    <?php if($user['verified']): ?>
                                        <span style="background: var(--success); color: white; padding: 0.25rem 0.75rem; 
                                                     border-radius: 20px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                            <i class="fas fa-check-circle"></i> Vérifié
                                        </span>
                                    <?php else: ?>
                                        <span style="background: var(--warning); color: white; padding: 0.25rem 0.75rem; 
                                                     border-radius: 20px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                            <i class="fas fa-clock"></i> Non vérifié
                                        </span>
                                    <?php endif; ?>
                                    
                                    <?php if($user['actif']): ?>
                                        <span style="background: var(--success); color: white; padding: 0.25rem 0.75rem; 
                                                     border-radius: 20px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                            <i class="fas fa-toggle-on"></i> Actif
                                        </span>
                                    <?php else: ?>
                                        <span style="background: var(--danger); color: white; padding: 0.25rem 0.75rem; 
                                                     border-radius: 20px; font-size: 0.8rem; display: inline-flex; align-items: center; gap: 0.25rem;">
                                            <i class="fas fa-toggle-off"></i> Inactif
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 1rem; text-align: center;">
                                <div style="font-size: 0.85rem; color: var(--text-light);">
                                    <div><i class="fas fa-home"></i> <?php echo $user['nb_biens']; ?> bien(s)</div>
                                    <div><i class="fas fa-envelope"></i> <?php echo $user['nb_messages']; ?> msg</div>
                                    <div><i class="fas fa-calendar"></i> <?php echo $user['nb_visites']; ?> visite(s)</div>
                                </div>
                            </td>
                            <td style="padding: 1rem;">
                                <div style="font-size: 0.85rem;">
                                    <div><?php echo formatDate($user['date_inscription']); ?></div>
                                    <?php if($user['derniere_connexion']): ?>
                                        <div style="color: var(--text-light);">
                                            Dernier: <?php echo timeAgo($user['derniere_connexion']); ?>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td style="padding: 1rem;">
                                <div style="display: flex; flex-direction: column; gap: 0.25rem;">
                                    <!-- Vérifier / Dévérifier -->
                                    <form method="POST" action="" style="display: inline;">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id_utilisateur']; ?>">
                                        <input type="hidden" name="action" value="<?php echo $user['verified'] ? 'unverify' : 'verify'; ?>">
                                        <input type="hidden" name="current_page" value="<?php echo $current_page; ?>">
                                        <button type="submit" class="btn <?php echo $user['verified'] ? 'btn-warning' : 'btn-success'; ?>" 
                                                style="width: 100%; padding: 0.5rem; font-size: 0.85rem;">
                                            <i class="fas fa-<?php echo $user['verified'] ? 'times' : 'check'; ?>-circle"></i>
                                            <?php echo $user['verified'] ? 'Dévérifier' : 'Vérifier'; ?>
                                        </button>
                                    </form>
                                    
                                    <!-- Activer / Désactiver -->
                                    <form method="POST" action="" style="display: inline;">
                                        <input type="hidden" name="user_id" value="<?php echo $user['id_utilisateur']; ?>">
                                        <input type="hidden" name="action" value="<?php echo $user['actif'] ? 'deactivate' : 'activate'; ?>">
                                        <input type="hidden" name="current_page" value="<?php echo $current_page; ?>">
                                        <button type="submit" class="btn <?php echo $user['actif'] ? 'btn-warning' : 'btn-success'; ?>" 
                                                style="width: 100%; padding: 0.5rem; font-size: 0.85rem;">
                                            <i class="fas fa-toggle-<?php echo $user['actif'] ? 'off' : 'on'; ?>"></i>
                                            <?php echo $user['actif'] ? 'Désactiver' : 'Activer'; ?>
                                        </button>
                                    </form>
                                    
                                    <!-- Supprimer -->
                                    <?php if($user['id_utilisateur'] != $_SESSION['user_id']): ?>
                                        <form method="POST" action="" style="display: inline;">
                                            <input type="hidden" name="user_id" value="<?php echo $user['id_utilisateur']; ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="current_page" value="<?php echo $current_page; ?>">
                                            <button type="submit" class="btn btn-danger" 
                                                    onclick="return confirm('ATTENTION ! Supprimer cet utilisateur et toutes ses données ?')"
                                                    style="width: 100%; padding: 0.5rem; font-size: 0.85rem;">
                                                <i class="fas fa-trash"></i> Supprimer
                                            </button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        
        <?php if(count($utilisateurs) == 0): ?>
            <div style="padding: 3rem; text-align: center; color: var(--text-light);">
                <i class="fas fa-users" style="font-size: 3rem; margin-bottom: 1rem; opacity: 0.3;"></i>
                <p>Aucun utilisateur trouvé</p>
            </div>
        <?php endif; ?>
        
        <!-- Pagination -->
        <?php if($total_pages > 1): ?>
            <div style="padding: 1.5rem; border-top: 1px solid var(--border-color); 
                        display: flex; justify-content: center; align-items: center; gap: 0.5rem;">
                
                <!-- Bouton Précédent -->
                <?php if($current_page > 1): ?>
                    <a href="?<?php 
                        $params = $_GET;
                        $params['page'] = $current_page - 1;
                        echo http_build_query($params);
                    ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                        <i class="fas fa-chevron-left"></i> Précédent
                    </a>
                <?php endif; ?>

                <!-- Numéros de page -->
                <?php
                $max_visible_pages = 5;
                $start_page = max(1, $current_page - floor($max_visible_pages / 2));
                $end_page = min($total_pages, $start_page + $max_visible_pages - 1);
                $start_page = max(1, $end_page - $max_visible_pages + 1);
                
                if($start_page > 1): ?>
                    <a href="?<?php 
                        $params = $_GET;
                        $params['page'] = 1;
                        echo http_build_query($params);
                    ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">1</a>
                    <?php if($start_page > 2): ?>
                        <span style="padding: 0.5rem;">...</span>
                    <?php endif; ?>
                <?php endif; ?>

                <?php for($i = $start_page; $i <= $end_page; $i++): ?>
                    <?php if($i == $current_page): ?>
                        <span class="btn btn-primary" style="padding: 0.5rem 0.75rem;"><?php echo $i; ?></span>
                    <?php else: ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $i;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">
                            <?php echo $i; ?>
                        </a>
                    <?php endif; ?>
                <?php endfor; ?>

                <?php if($end_page < $total_pages): ?>
                    <?php if($end_page < $total_pages - 1): ?>
                        <span style="padding: 0.5rem;">...</span>
                    <?php endif; ?>
                    <a href="?<?php 
                        $params = $_GET;
                        $params['page'] = $total_pages;
                        echo http_build_query($params);
                    ?>" class="btn btn-outline" style="padding: 0.5rem 0.75rem;">
                        <?php echo $total_pages; ?>
                    </a>
                <?php endif; ?>

                <!-- Bouton Suivant -->
                <?php if($current_page < $total_pages): ?>
                    <a href="?<?php 
                        $params = $_GET;
                        $params['page'] = $current_page + 1;
                        echo http_build_query($params);
                    ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                        Suivant <i class="fas fa-chevron-right"></i>
                    </a>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>