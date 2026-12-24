<?php
$page_title = "Gestion des Biens";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('../auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'] ?? 'client';

// MODE ÉDITION - Si un ID est fourni
$bien_id = $_GET['id'] ?? 0;
$is_edit_mode = ($bien_id > 0);

// ============================================
// PARTIE 1: LOGIQUE POUR MODIFIER UN BIEN (si edit mode)
// ============================================
if($is_edit_mode) {
    $check_query = "SELECT b.*, u.id_utilisateur, u.role as user_role, u.nom, u.prenom 
                    FROM Bien b 
                    JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur 
                    WHERE b.id_bien = :bien_id";

    $stmt_check = $db->prepare($check_query);
    $stmt_check->bindParam(':bien_id', $bien_id);
    $stmt_check->execute();
    $bien = $stmt_check->fetch();

    if(!$bien) {
        setFlash('danger', 'Bien introuvable');
        redirect('./mes-biens.php');
    }

    // VÉRIFICATION DES DROITS SELON LE RÔLE
    $can_edit = false;
    $is_proprietaire = ($bien['id_utilisateur'] == $user_id);
    $message_role = '';

    switch($user_role) {
        case 'admin':
            $can_edit = true;
            $message_role = "Vous modifiez ce bien en tant qu'administrateur";
            break;
            
        case 'agent':
            if($bien['user_role'] == 'client') {
                $assign_query = "SELECT * FROM Agent_Client 
                                WHERE id_agent = :agent_id 
                                AND id_client = :client_id";
                $stmt_assign = $db->prepare($assign_query);
                $stmt_assign->bindParam(':agent_id', $user_id);
                $stmt_assign->bindParam(':client_id', $bien['id_utilisateur']);
                $stmt_assign->execute();
                
                $can_edit = ($stmt_assign->rowCount() > 0);
                $message_role = $can_edit 
                    ? "Vous modifiez ce bien pour votre client {$bien['prenom']} {$bien['nom']}" 
                    : "Accès refusé : vous n'êtes pas assigné à ce client";
            } else if($is_proprietaire) {
                $can_edit = true;
                $message_role = "Vous modifiez votre propre bien";
            } else {
                $message_role = "Accès refusé : vous n'êtes pas le propriétaire";
            }
            break;
            
        case 'client':
            $can_edit = $is_proprietaire;
            $message_role = $is_proprietaire 
                ? "Vous modifiez votre bien" 
                : "Accès refusé : vous n'êtes pas le propriétaire";
            break;
            
        default:
            $can_edit = false;
            $message_role = "Rôle non reconnu";
    }

    if(!$can_edit) {
        setFlash('danger', $message_role);
        redirect('./mes-biens.php');
    }

    // Traitement du formulaire de modification
    if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_bien'])) {
        $titre = trim($_POST['titre']);
        $description = trim($_POST['description']);
        $type_transaction = $_POST['type_transaction'];
        $prix = $_POST['prix'];
        $surface = $_POST['surface'] ?: null;
        $id_type = $_POST['type'];
        $id_quartier = $_POST['quartier'] ?: null;
        $nb_chambres = $_POST['nb_chambres'] ?: 0;
        $nb_salles_bain = $_POST['nb_salles_bain'] ?: 0;
        $annee_construction = $_POST['annee_construction'] ?: null;
        $etat = $_POST['etat'];
        $meuble = isset($_POST['meuble']) ? 1 : 0;
        $statut = $_POST['statut'];
        $immatriculation = $_POST['immatriculation'] ?: null;
        $adresse_complete = $_POST['adresse_complete'] ?: null;
        
        // Champs spécifiques selon le rôle
        $admin_notes = $_POST['admin_notes'] ?? null;
        $priorite = $_POST['priorite'] ?? 'normal';
        $force_statut = $_POST['force_statut'] ?? null;
        
        $update_query = "UPDATE Bien SET 
                        titre = :titre, description = :description, surface = :surface,
                        prix = :prix, type_transaction = :type_transaction, etat = :etat,
                        nb_chambres = :nb_chambres, nb_salles_bain = :nb_salles_bain,
                        annee_construction = :annee_construction, meuble = :meuble,
                        id_type = :id_type, id_quartier = :id_quartier,
                        immatriculation = :immatriculation, adresse_complete = :adresse_complete,
                        statut = :statut";
        
        if(in_array($user_role, ['admin', 'agent'])) {
            $update_query .= ", priorite = :priorite";
        }
        if($user_role == 'admin' && $admin_notes) {
            $update_query .= ", admin_notes = :admin_notes";
        }
        if($user_role == 'admin' && $force_statut) {
            $update_query .= ", force_statut = :force_statut";
        }
        
        $update_query .= " WHERE id_bien = :bien_id";
        
        $stmt = $db->prepare($update_query);
        $stmt->bindParam(':titre', $titre);
        $stmt->bindParam(':description', $description);
        $stmt->bindParam(':surface', $surface);
        $stmt->bindParam(':prix', $prix);
        $stmt->bindParam(':type_transaction', $type_transaction);
        $stmt->bindParam(':etat', $etat);
        $stmt->bindParam(':nb_chambres', $nb_chambres);
        $stmt->bindParam(':nb_salles_bain', $nb_salles_bain);
        $stmt->bindParam(':annee_construction', $annee_construction);
        $stmt->bindParam(':meuble', $meuble);
        $stmt->bindParam(':id_type', $id_type);
        $stmt->bindParam(':id_quartier', $id_quartier);
        $stmt->bindParam(':immatriculation', $immatriculation);
        $stmt->bindParam(':adresse_complete', $adresse_complete);
        $stmt->bindParam(':statut', $statut);
        $stmt->bindParam(':bien_id', $bien_id);
        
        if(in_array($user_role, ['admin', 'agent'])) {
            $stmt->bindParam(':priorite', $priorite);
        }
        if($user_role == 'admin' && $admin_notes) {
            $stmt->bindParam(':admin_notes', $admin_notes);
        }
        if($user_role == 'admin' && $force_statut) {
            $stmt->bindParam(':force_statut', $force_statut);
        }
        
        if($stmt->execute()) {
            // Gestion des nouvelles images
            if(isset($_FILES['images']) && count($_FILES['images']['name']) > 0) {
                $upload_dir = "../../assets/images/biens/";
                
                for($i = 0; $i < count($_FILES['images']['name']); $i++) {
                    if($_FILES['images']['error'][$i] == 0) {
                        $file_ext = pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION);
                        $new_filename = uniqid() . '.' . $file_ext;
                        $target_path = $upload_dir . $new_filename;
                        
                        if(move_uploaded_file($_FILES['images']['tmp_name'][$i], $target_path)) {
                            $url_media = 'assets/images/biens/' . $new_filename;
                            
                            $ordre_query = "SELECT MAX(ordre) as max_ordre FROM Media WHERE id_bien = :bien_id";
                            $stmt_ordre = $db->prepare($ordre_query);
                            $stmt_ordre->bindParam(':bien_id', $bien_id);
                            $stmt_ordre->execute();
                            $ordre_result = $stmt_ordre->fetch();
                            $ordre = ($ordre_result['max_ordre'] ?? -1) + 1;
                            
                            $insert_media = "INSERT INTO Media (id_bien, url_media, type_media, ordre, is_principal)
                                           VALUES (:bien_id, :url_media, 'photo', :ordre, 0)";
                            $stmt_media = $db->prepare($insert_media);
                            $stmt_media->bindParam(':bien_id', $bien_id);
                            $stmt_media->bindParam(':url_media', $url_media);
                            $stmt_media->bindParam(':ordre', $ordre);
                            $stmt_media->execute();
                        }
                    }
                }
            }
            
            setFlash('success', 'Bien modifié avec succès');
            redirect('./detail.php?id=' . $bien_id);
        } else {
            setFlash('danger', 'Erreur lors de la modification');
        }
    }

    // Suppression d'une image
    if(isset($_GET['delete_media'])) {
        $media_id = $_GET['delete_media'];
        $delete_query = "DELETE FROM Media WHERE id_media = :media_id AND id_bien = :bien_id";
        $stmt_del = $db->prepare($delete_query);
        $stmt_del->bindParam(':media_id', $media_id);
        $stmt_del->bindParam(':bien_id', $bien_id);
        
        if($stmt_del->execute()) {
            setFlash('success', 'Image supprimée');
            redirect('./mes-biens.php?id=' . $bien_id);
        }
    }

    // Définir image principale
    if(isset($_GET['set_principal'])) {
        $media_id = $_GET['set_principal'];
        
        $update_all = "UPDATE Media SET is_principal = 0 WHERE id_bien = :bien_id";
        $stmt_all = $db->prepare($update_all);
        $stmt_all->bindParam(':bien_id', $bien_id);
        $stmt_all->execute();
        
        $update_principal = "UPDATE Media SET is_principal = 1 WHERE id_media = :media_id";
        $stmt_prin = $db->prepare($update_principal);
        $stmt_prin->bindParam(':media_id', $media_id);
        
        if($stmt_prin->execute()) {
            setFlash('success', 'Image principale modifiée');
            redirect('./mes-biens.php?id=' . $bien_id);
        }
    }

    // Récupérer les médias existants
    $query_media = "SELECT * FROM Media WHERE id_bien = :bien_id ORDER BY is_principal DESC, ordre ASC";
    $stmt_media = $db->prepare($query_media);
    $stmt_media->bindParam(':bien_id', $bien_id);
    $stmt_media->execute();
    $medias = $stmt_media->fetchAll();

    // Récupérer les infos complètes du bien
    $query_full = "SELECT b.*, q.id_commune, c.id_province, p.id_region
                   FROM Bien b
                   LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
                   LEFT JOIN Commune c ON q.id_commune = c.id_commune
                   LEFT JOIN Province p ON c.id_province = p.id_province
                   WHERE b.id_bien = :bien_id";
    $stmt_full = $db->prepare($query_full);
    $stmt_full->bindParam(':bien_id', $bien_id);
    $stmt_full->execute();
    $bien_full = $stmt_full->fetch();
}

// ============================================
// PARTIE 2: LOGIQUE POUR LA LISTE DES BIENS
// ============================================

// Traitement suppression (si pas en mode édition)
if(!$is_edit_mode && isset($_GET['delete']) && !empty($_GET['delete'])) {
    $delete_id = $_GET['delete'];
    
    // Construire la requête selon le rôle
    if($user_role == 'admin') {
        $check_query = "SELECT id_bien FROM Bien WHERE id_bien = :bien_id";
        $params = [':bien_id' => $delete_id];
    } elseif($user_role == 'agent') {
        $check_query = "SELECT b.id_bien FROM Bien b
                       LEFT JOIN Agent_Client ac ON b.id_utilisateur = ac.id_client AND ac.id_agent = :agent_id
                       WHERE b.id_bien = :bien_id 
                       AND (b.id_utilisateur = :user_id OR ac.id_client IS NOT NULL)";
        $params = [':bien_id' => $delete_id, ':agent_id' => $user_id, ':user_id' => $user_id];
    } else {
        $check_query = "SELECT id_bien FROM Bien WHERE id_bien = :bien_id AND id_utilisateur = :user_id";
        $params = [':bien_id' => $delete_id, ':user_id' => $user_id];
    }
    
    $stmt_check = $db->prepare($check_query);
    foreach($params as $key => $value) {
        $stmt_check->bindValue($key, $value);
    }
    $stmt_check->execute();
    
    if($stmt_check->rowCount() > 0) {
        $delete_query = "DELETE FROM Bien WHERE id_bien = :bien_id";
        $stmt_del = $db->prepare($delete_query);
        $stmt_del->bindParam(':bien_id', $delete_id);
        
        if($stmt_del->execute()) {
            setFlash('success', 'Bien supprimé avec succès');
        } else {
            setFlash('danger', 'Erreur lors de la suppression');
        }
    } else {
        setFlash('danger', 'Bien introuvable ou accès non autorisé');
    }
    
    redirect('./mes-biens.php');
}

// Filtres
$statut_filter = $_GET['statut'] ?? '';
$type_filter = $_GET['type'] ?? '';

// Paramètres de pagination
$biens_par_page = 4;
$page = $_GET['page'] ?? 1;
$page = max(1, (int)$page);
$offset = ($page - 1) * $biens_par_page;

// Compter le nombre total de biens avec filtres
$query_count = "SELECT COUNT(*) as total
          FROM Bien b
          LEFT JOIN Type t ON b.id_type = t.id_type
          LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
          LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
          LEFT JOIN Commune co ON q.id_commune = co.id_commune
          WHERE 1=1";

$params_count = [];

// Ajouter les conditions selon le rôle
if($user_role == 'admin') {
    // Admin voit tous les biens
} elseif($user_role == 'agent') {
    // Agent voit ses propres biens + ceux de ses clients
    $query_count .= " AND (b.id_utilisateur = :user_id 
                    OR b.id_utilisateur IN (
                        SELECT ac.id_client FROM Agent_Client ac WHERE ac.id_agent = :agent_id
                    ))";
    $params_count[':user_id'] = $user_id;
    $params_count[':agent_id'] = $user_id;
} else {
    // Client ne voit que ses propres biens
    $query_count .= " AND b.id_utilisateur = :user_id";
    $params_count[':user_id'] = $user_id;
}

// Appliquer les filtres
if($statut_filter) {
    $query_count .= " AND b.statut = :statut";
    $params_count[':statut'] = $statut_filter;
}

if($type_filter) {
    $query_count .= " AND b.type_transaction = :type";
    $params_count[':type'] = $type_filter;
}

$stmt_count = $db->prepare($query_count);
foreach($params_count as $key => $value) {
    $stmt_count->bindValue($key, $value);
}
$stmt_count->execute();
$total_biens = $stmt_count->fetch()['total'];
$total_pages = ceil($total_biens / $biens_par_page);

// Calculer la plage affichée
$debut = ($page - 1) * $biens_par_page + 1;
$fin = min($page * $biens_par_page, $total_biens);

// Récupérer les biens selon le rôle avec pagination
$query = "SELECT b.*, t.nom_type, c.nom_categorie, q.nom_quartier, co.nom_commune,
                 (SELECT url_media FROM Media WHERE id_bien = b.id_bien AND is_principal = 1 LIMIT 1) as url_media,
                 COUNT(DISTINCT f.id_favori) as nb_favoris,
                 COUNT(DISTINCT v.id_visite) as nb_visites,
                 COUNT(DISTINCT msg.id_message) as nb_messages
          FROM Bien b
          LEFT JOIN Type t ON b.id_type = t.id_type
          LEFT JOIN Categorie c ON t.id_categorie = c.id_categorie
          LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
          LEFT JOIN Commune co ON q.id_commune = co.id_commune
          LEFT JOIN Favoris f ON b.id_bien = f.id_bien
          LEFT JOIN Visite v ON b.id_bien = v.id_bien
          LEFT JOIN Message msg ON b.id_bien = msg.id_bien
          WHERE 1=1";

$params = [];

// Ajouter les conditions selon le rôle
if($user_role == 'admin') {
    // Admin voit tous les biens
} elseif($user_role == 'agent') {
    // Agent voit ses propres biens + ceux de ses clients
    $query .= " AND (b.id_utilisateur = :user_id 
               OR b.id_utilisateur IN (
                   SELECT ac.id_client FROM Agent_Client ac WHERE ac.id_agent = :agent_id
               ))";
    $params[':user_id'] = $user_id;
    $params[':agent_id'] = $user_id;
} else {
    // Client ne voit que ses propres biens
    $query .= " AND b.id_utilisateur = :user_id";
    $params[':user_id'] = $user_id;
}

// Appliquer les filtres
if($statut_filter) {
    $query .= " AND b.statut = :statut";
    $params[':statut'] = $statut_filter;
}

if($type_filter) {
    $query .= " AND b.type_transaction = :type";
    $params[':type'] = $type_filter;
}

$query .= " GROUP BY b.id_bien ORDER BY b.date_creation DESC LIMIT :limit OFFSET :offset";

$stmt = $db->prepare($query);
foreach($params as $key => $value) {
    $stmt->bindValue($key, $value);
}
$stmt->bindValue(':limit', $biens_par_page, PDO::PARAM_INT);
$stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$mes_biens = $stmt->fetchAll();

// Statistiques selon le rôle (total sans filtres pour stats)
$stats_query = "SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN statut = 'disponible' THEN 1 ELSE 0 END) as disponibles,
    SUM(CASE WHEN statut = 'vendu' THEN 1 ELSE 0 END) as vendus,
    SUM(CASE WHEN statut = 'loué' THEN 1 ELSE 0 END) as loues,
    SUM(vue_count) as total_vues
    FROM Bien b WHERE 1=1";

$stats_params = [];

if($user_role == 'admin') {
    // Admin: toutes les statistiques
} elseif($user_role == 'agent') {
    $stats_query .= " AND (b.id_utilisateur = :user_id 
                    OR b.id_utilisateur IN (
                        SELECT ac.id_client FROM Agent_Client ac WHERE ac.id_agent = :agent_id
                    ))";
    $stats_params[':user_id'] = $user_id;
    $stats_params[':agent_id'] = $user_id;
} else {
    $stats_query .= " AND b.id_utilisateur = :user_id";
    $stats_params[':user_id'] = $user_id;
}

$stmt_stats = $db->prepare($stats_query);
foreach($stats_params as $key => $value) {
    $stmt_stats->bindValue($key, $value);
}
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Récupérer les catégories et régions (pour le formulaire d'édition)
if($is_edit_mode) {
    $query_categories = "SELECT * FROM Categorie ORDER BY nom_categorie";
    $stmt_cat = $db->prepare($query_categories);
    $stmt_cat->execute();
    $categories = $stmt_cat->fetchAll();

    $query_regions = "SELECT * FROM Region ORDER BY nom_region";
    $stmt_reg = $db->prepare($query_regions);
    $stmt_reg->execute();
    $regions = $stmt_reg->fetchAll();

    // Récupérer les infos sur le propriétaire pour l'agent
    $proprietaire_info = null;
    if($user_role == 'agent' && $bien['user_role'] == 'client') {
        $query_client = "SELECT nom, prenom, email, telephone FROM Utilisateur WHERE id_utilisateur = :user_id";
        $stmt_client = $db->prepare($query_client);
        $stmt_client->bindParam(':user_id', $bien['id_utilisateur']);
        $stmt_client->execute();
        $proprietaire_info = $stmt_client->fetch();
    }
}
?>

<div class="container" style="max-width: 1200px; margin-top: 2rem; margin-bottom: 4rem;">
    
    <?php if($is_edit_mode): ?>
        <!-- ============================================
             MODE ÉDITION
        ============================================ -->
        <div style="background: white; padding: 3rem; border-radius: 12px; box-shadow: var(--shadow-hover);">
            <!-- En-tête avec info rôle -->
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
                <div>
                    <h1 style="color: var(--primary-color); margin-bottom: 0.5rem;">
                        <i class="fas fa-edit"></i> Modifier le Bien
                    </h1>
                    <div style="display: flex; align-items: center; gap: 1rem;">
                        <span class="badge <?php 
                            echo $user_role == 'admin' ? 'badge-danger' : 
                                 ($user_role == 'agent' ? 'badge-primary' : 'badge-secondary');
                        ?>" style="font-size: 0.8rem; padding: 0.25rem 0.75rem;">
                            <i class="fas fa-user"></i> <?php echo ucfirst($user_role); ?>
                        </span>
                        <span style="color: var(--text-light); font-size: 0.9rem;">
                            <?php echo $message_role; ?>
                        </span>
                    </div>
                </div>
                <a href="mes-biens.php" class="btn btn-outline">
                    <i class="fas fa-arrow-left"></i> Retour à la liste
                </a>
            </div>
            
            <!-- Info client pour agent -->
            <?php if($user_role == 'agent' && $proprietaire_info): ?>
            <div class="alert alert-info" style="margin-bottom: 2rem; border-left: 4px solid var(--primary-color);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <strong><i class="fas fa-user-circle"></i> Client :</strong>
                        <?php echo e($proprietaire_info['prenom'] . ' ' . $proprietaire_info['nom']); ?>
                        <?php if($proprietaire_info['telephone']): ?>
                            | <i class="fas fa-phone"></i> <?php echo e($proprietaire_info['telephone']); ?>
                        <?php endif; ?>
                        <?php if($proprietaire_info['email']): ?>
                            | <i class="fas fa-envelope"></i> <?php echo e($proprietaire_info['email']); ?>
                        <?php endif; ?>
                    </div>
                    <a href="../clients/modifier.php?id=<?php echo $bien['id_utilisateur']; ?>" 
                       class="btn btn-sm btn-outline" style="font-size: 0.8rem;">
                        <i class="fas fa-user-edit"></i> Voir le client
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="" enctype="multipart/form-data">
                <!-- Section Admin -->
                <?php if($user_role == 'admin'): ?>
                    <div class="admin-section" style="border: 2px solid #dc3545; padding: 1.5rem; margin-bottom: 2rem; border-radius: 8px; background: #fff5f5;">
                        <h3 style="color: #dc3545; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-shield-alt"></i> Options Administrateur
                        </h3>
                        <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                            <div class="form-group">
                                <label for="force_statut">Forcer le statut</label>
                                <select id="force_statut" name="force_statut" class="form-control">
                                    <option value="">Choisir une action...</option>
                                    <option value="verifie" <?php echo ($bien['force_statut'] ?? '') == 'verifie' ? 'selected' : ''; ?>>Marquer comme vérifié</option>
                                    <option value="suspendu" <?php echo ($bien['force_statut'] ?? '') == 'suspendu' ? 'selected' : ''; ?>>Suspendre l'annonce</option>
                                    <option value="urgence" <?php echo ($bien['force_statut'] ?? '') == 'urgence' ? 'selected' : ''; ?>>Marquer comme urgence</option>
                                </select>
                            </div>
                            <div class="form-group">
                                <label for="admin_notes">Notes internes (admin)</label>
                                <textarea id="admin_notes" name="admin_notes" class="form-control" rows="2" 
                                          placeholder="Notes pour l'équipe administrative"><?php echo e($bien['admin_notes'] ?? ''); ?></textarea>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Section Admin + Agent -->
                <?php if(in_array($user_role, ['admin', 'agent'])): ?>
                    <div class="professional-section" style="border: 2px solid #007bff; padding: 1.5rem; margin-bottom: 2rem; border-radius: 8px; background: #f0f8ff;">
                        <h3 style="color: #007bff; margin-bottom: 1rem; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-user-tie"></i> Options Professionnelles
                        </h3>
                        <div class="form-group" style="max-width: 300px;">
                            <label for="priorite">Priorité de publication</label>
                            <select id="priorite" name="priorite" class="form-control">
                                <option value="normal" <?php echo ($bien['priorite'] ?? 'normal') == 'normal' ? 'selected' : ''; ?>>Normale</option>
                                <option value="boost" <?php echo ($bien['priorite'] ?? 'normal') == 'boost' ? 'selected' : ''; ?>>Boostée (+)</option>
                                <option value="vip" <?php echo ($bien['priorite'] ?? 'normal') == 'vip' ? 'selected' : ''; ?>>VIP (+++)</option>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>
                
                <!-- Information pour client -->
                <?php if($user_role == 'client'): ?>
                    <div class="client-info" style="background: #f8f9fa; padding: 1rem 1.5rem; border-radius: 8px; margin-bottom: 2rem; border-left: 4px solid #28a745;">
                        <p style="margin: 0; display: flex; align-items: center; gap: 0.5rem;">
                            <i class="fas fa-info-circle" style="color: #28a745;"></i>
                            Vous modifiez votre propre bien. Les modifications seront appliquées immédiatement.
                        </p>
                    </div>
                <?php endif; ?>
                
                <!-- Formulaire de modification... -->
<!-- Informations Principales -->
<h3 style="margin-bottom: 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-info-circle"></i> Informations Principales
</h3>

<div class="form-group">
    <label for="titre">Titre de l'annonce *</label>
    <input type="text" id="titre" name="titre" class="form-control" required 
           value="<?php echo e($bien['titre']); ?>">
</div>

<div class="form-group">
    <label for="description">Description détaillée *</label>
    <textarea id="description" name="description" class="form-control" required 
              rows="6"><?php echo e($bien['description']); ?></textarea>
</div>

<div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem;">
    <div class="form-group">
        <label for="type_transaction">Type de transaction *</label>
        <select id="type_transaction" name="type_transaction" class="form-control" required>
            <option value="vente" <?php echo $bien['type_transaction'] == 'vente' ? 'selected' : ''; ?>>Vente</option>
            <option value="location" <?php echo $bien['type_transaction'] == 'location' ? 'selected' : ''; ?>>Location</option>
            <option value="vacation" <?php echo $bien['type_transaction'] == 'vacation' ? 'selected' : ''; ?>>Vacation</option>
        </select>
    </div>
    
    <div class="form-group">
        <label for="prix">Prix (DH) *</label>
        <input type="number" id="prix" name="prix" class="form-control" required 
               value="<?php echo $bien['prix']; ?>" min="0">
    </div>
    
    <div class="form-group">
        <label for="surface">Surface (m²)</label>
        <input type="number" id="surface" name="surface" class="form-control" 
               value="<?php echo $bien['surface']; ?>" min="0" step="0.01">
    </div>
</div>

<div class="form-group">
    <label for="statut">Statut *</label>
    <select id="statut" name="statut" class="form-control" required>
        <option value="disponible" <?php echo $bien['statut'] == 'disponible' ? 'selected' : ''; ?>>Disponible</option>
        <option value="en attente" <?php echo $bien['statut'] == 'en attente' ? 'selected' : ''; ?>>En attente</option>
        <option value="vendu" <?php echo $bien['statut'] == 'vendu' ? 'selected' : ''; ?>>Vendu</option>
        <option value="loué" <?php echo $bien['statut'] == 'loué' ? 'selected' : ''; ?>>Loué</option>
        <option value="archivé" <?php echo $bien['statut'] == 'archivé' ? 'selected' : ''; ?>>Archivé</option>
    </select>
</div>

<!-- Catégorie et Type -->
<h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-tag"></i> Catégorie et Type
</h3>

<div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
    <div class="form-group">
        <label for="categorie">Catégorie *</label>
        <select id="categorie" name="categorie" class="form-control" required 
                onchange="loadTypes(this.value)">
            <option disabled selected value="">Sélectionnez une catégorie</option>
            <?php foreach($categories as $cat): ?>
                <option value="<?php echo $cat['id_categorie']; ?>">
                    <?php echo e($cat['nom_categorie']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="form-group">
        <label for="type">Type de bien *</label>
        <select id="type" name="type" class="form-control" required>
            <option value="<?php echo $bien['id_type']; ?>" selected>Type actuel</option>
        </select>
    </div>
</div>

<!-- Caractéristiques -->
<h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-home"></i> Caractéristiques
</h3>

<div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem;">
    <div class="form-group">
        <label for="nb_chambres">Chambres</label>
        <input type="number" id="nb_chambres" name="nb_chambres" class="form-control" 
               min="0" value="<?php echo $bien['nb_chambres']; ?>">
    </div>
    
    <div class="form-group">
        <label for="nb_salles_bain">Salles de bain</label>
        <input type="number" id="nb_salles_bain" name="nb_salles_bain" class="form-control" 
               min="0" value="<?php echo $bien['nb_salles_bain']; ?>">
    </div>
    
    <div class="form-group">
        <label for="annee_construction">Année</label>
        <input type="number" id="annee_construction" name="annee_construction" class="form-control" 
               min="1900" max="<?php echo date('Y'); ?>" value="<?php echo $bien['annee_construction']; ?>">
    </div>
    
    <div class="form-group">
        <label for="etat">État</label>
        <select id="etat" name="etat" class="form-control">
            <option value="Bon état" <?php echo $bien['etat'] == 'Bon état' ? 'selected' : ''; ?>>Bon état</option>
            <option value="Neuf" <?php echo $bien['etat'] == 'Neuf' ? 'selected' : ''; ?>>Neuf</option>
            <option value="Excellent" <?php echo $bien['etat'] == 'Excellent' ? 'selected' : ''; ?>>Excellent</option>
            <option value="Rénové" <?php echo $bien['etat'] == 'Rénové' ? 'selected' : ''; ?>>Rénové</option>
            <option value="Luxe" <?php echo $bien['etat'] == 'Luxe' ? 'selected' : ''; ?>>Luxe</option>
            <option value="Nu" <?php echo $bien['etat'] == 'Nu' ? 'selected' : ''; ?>>Nu</option>
        </select>
    </div>
</div>

<div class="form-group">
    <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
        <input type="checkbox" name="meuble" id="meuble" <?php echo $bien['meuble'] ? 'checked' : ''; ?>>
        <span>Bien meublé</span>
    </label>
</div>

<div class="form-group">
    <label for="immatriculation">Immatriculation cadastrale</label>
    <input type="text" id="immatriculation" name="immatriculation" class="form-control" 
           value="<?php echo e($bien['immatriculation']); ?>">
</div>

<!-- Localisation -->
<h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-map-marker-alt"></i> Localisation
</h3>

<div style="display: grid; grid-template-columns: repeat(2, 1fr); gap: 1rem;">
    <div class="form-group">
        <label for="region">Région</label>
        <select id="region" name="region" class="form-control" 
                onchange="loadProvinces(this.value, 'province')">
            <option disabled selected value="">Sélectionnez une région</option>
            <?php foreach($regions as $region): ?>
                <option value="<?php echo $region['id_region']; ?>"
                        <?php echo ($bien_full['id_region'] == $region['id_region']) ? 'selected' : ''; ?>>
                    <?php echo e($region['nom_region']); ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    
    <div class="form-group">
        <label for="province">Province</label>
        <select id="province" name="province" class="form-control"
                onchange="loadCommunes(this.value, 'commune')">
            <option disabled selected value="">Sélectionnez d'abord une région</option>
        </select>
    </div>
    
    <div class="form-group">
        <label for="commune">Commune</label>
        <select id="commune" name="commune" class="form-control"
                onchange="loadQuartiers(this.value, 'quartier')">
            <option disabled selected value="">Sélectionnez d'abord une province</option>
        </select>
    </div>
    
    <div class="form-group">
        <label for="quartier">Quartier</label>
        <select id="quartier" name="quartier" class="form-control">
            <option disabled selected value="">Sélectionnez d'abord une commune</option>
        </select>
    </div>
</div>

<div class="form-group">
    <label for="adresse_complete">Adresse complète</label>
    <input type="text" id="adresse_complete" name="adresse_complete" class="form-control" 
           value="<?php echo e($bien['adresse_complete']); ?>">
</div>

<!-- Photos Existantes -->
<h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-images"></i> Photos Existantes
</h3>

<?php if(count($medias) > 0): ?>
    <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(200px, 1fr)); gap: 1rem; margin-bottom: 2rem;">
        <?php foreach($medias as $media): ?>
            <div style="position: relative; border: 2px solid <?php echo $media['is_principal'] ? 'var(--primary-color)' : 'var(--border-color)'; ?>; border-radius: 8px; overflow: hidden;">
                <img src="../../<?php echo $media['url_media']; ?>" 
                     style="width: 100%; height: 150px; object-fit: cover;">
                
                <?php if($media['is_principal']): ?>
                    <div style="position: absolute; top: 5px; left: 5px; background: var(--primary-color); 
                                color: white; padding: 0.25rem 0.5rem; border-radius: 4px; font-size: 0.75rem;">
                        <i class="fas fa-star"></i> Principale
                    </div>
                <?php endif; ?>
                
                <div style="position: absolute; bottom: 5px; right: 5px; display: flex; gap: 0.5rem;">
                    <?php if(!$media['is_principal']): ?>
                        <a href="?id=<?php echo $bien_id; ?>&set_principal=<?php echo $media['id_media']; ?>"
                           style="background: var(--success); color: white; padding: 0.5rem; 
                                  border-radius: 4px; text-decoration: none;"
                           title="Définir comme principale">
                            <i class="fas fa-star"></i>
                        </a>
                    <?php endif; ?>
                    
                    <a href="?id=<?php echo $bien_id; ?>&delete_media=<?php echo $media['id_media']; ?>"
                       onclick="return confirm('Supprimer cette image ?')"
                       style="background: var(--danger); color: white; padding: 0.5rem; 
                              border-radius: 4px; text-decoration: none;"
                       title="Supprimer">
                        <i class="fas fa-trash"></i>
                    </a>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php else: ?>
    <p style="color: var(--text-light); padding: 2rem; text-align: center; background: var(--bg-light); border-radius: 8px;">
        Aucune photo. Ajoutez-en ci-dessous.
    </p>
<?php endif; ?>

<!-- Ajouter de Nouvelles Photos -->
<h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
    <i class="fas fa-camera"></i> Ajouter de Nouvelles Photos
</h3>

<div class="form-group">
    <label for="images">Sélectionner des photos</label>
    <input type="file" id="images" name="images[]" class="form-control" 
           accept="image/*" multiple>
    <small style="color: var(--text-light);">Max. 5MB par image, formats acceptés: JPG, PNG, GIF</small>
</div>

<!-- Boutons -->
<div style="display: flex; gap: 1rem; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--border-color);">
    <button type="submit" name="update_bien" class="btn btn-primary" style="flex: 1;">
        <i class="fas fa-save"></i> Enregistrer les modifications
    </button>
    <a href="mes-biens.php" class="btn btn-outline" style="flex: 1; text-align: center;">
        <i class="fas fa-times"></i> Annuler
    </a>
</div>
                
            </form>
        </div>
        
    <?php else: ?>
        <!-- ============================================
             MODE LISTE DES BIENS
        ============================================ -->
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
            <h1>
                <i class="fas fa-home"></i> Mes Biens
                <span style="font-size: 1rem; color: var(--text-light); font-weight: normal;">
                    (<?php echo $total_biens; ?> bien<?php echo $total_biens > 1 ? 's' : ''; ?>)
                </span>
            </h1>
            
            <div style="display: flex; gap: 1rem;">
                <a href="publier.php" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> Publier un bien
                </a>
            </div>
        </div>
        
        <!-- Statistiques -->
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem; margin-bottom: 2rem;">
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">Total</p>
                        <h2 style="font-size: 2rem; color: var(--primary-color);"><?php echo $stats['total']; ?></h2>
                    </div>
                    <i class="fas fa-home" style="font-size: 3rem; color: var(--primary-color); opacity: 0.2;"></i>
                </div>
            </div>
            
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">Disponibles</p>
                        <h2 style="font-size: 2rem; color: var(--success);"><?php echo $stats['disponibles']; ?></h2>
                    </div>
                    <i class="fas fa-check-circle" style="font-size: 3rem; color: var(--success); opacity: 0.2;"></i>
                </div>
            </div>
            
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">Vendus</p>
                        <h2 style="font-size: 2rem; color: var(--info);"><?php echo $stats['vendus']; ?></h2>
                    </div>
                    <i class="fas fa-handshake" style="font-size: 3rem; color: var(--info); opacity: 0.2;"></i>
                </div>
            </div>
            
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">Loués</p>
                        <h2 style="font-size: 2rem; color: var(--warning);"><?php echo $stats['loues']; ?></h2>
                    </div>
                    <i class="fas fa-key" style="font-size: 3rem; color: var(--warning); opacity: 0.2;"></i>
                </div>
            </div>
            
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow);">
                <div style="display: flex; justify-content: space-between; align-items: center;">
                    <div>
                        <p style="color: var(--text-light); margin-bottom: 0.5rem;">Vues Totales</p>
                        <h2 style="font-size: 2rem; color: var(--danger);"><?php echo number_format($stats['total_vues']); ?></h2>
                    </div>
                    <i class="fas fa-eye" style="font-size: 3rem; color: var(--danger); opacity: 0.2;"></i>
                </div>
            </div>
        </div>
        
        <!-- Info pagination -->
        <div style="background: white; padding: 1rem 1.5rem; border-radius: 12px; box-shadow: var(--shadow); 
                    margin-bottom: 1rem; display: flex; justify-content: space-between; align-items: center;">
            <span style="font-weight: 600; font-size: 0.95rem;">
                Affichage de <?php echo $debut; ?> à <?php echo $fin; ?> sur <?php echo $total_biens; ?> 
                bien<?php echo $total_biens > 1 ? 's' : ''; ?>
            </span>
            
            <?php if($total_pages > 1): ?>
                <div style="display: flex; gap: 0.5rem; align-items: center;">
                    <!-- Bouton Précédent -->
                    <?php if($page > 1): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page - 1;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.25rem 0.75rem; font-size: 0.85rem;">
                            <i class="fas fa-chevron-left"></i>
                        </a>
                    <?php endif; ?>
                    
                    <!-- Pages -->
                    <?php
                    $max_visible_pages = 5;
                    $start_page = max(1, $page - floor($max_visible_pages / 2));
                    $end_page = min($total_pages, $start_page + $max_visible_pages - 1);
                    $start_page = max(1, $end_page - $max_visible_pages + 1);
                    
                    if($start_page > 1): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = 1;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">1</a>
                        <?php if($start_page > 2): ?>
                            <span style="padding: 0 0.25rem; color: var(--text-light);">...</span>
                        <?php endif; ?>
                    <?php endif; ?>
                    
                    <?php for($i = $start_page; $i <= $end_page; $i++): ?>
                        <?php if($i == $page): ?>
                            <span class="btn btn-primary" style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">
                                <?php echo $i; ?>
                            </span>
                        <?php else: ?>
                            <a href="?<?php 
                                $params = $_GET;
                                $params['page'] = $i;
                                echo http_build_query($params);
                            ?>" class="btn btn-outline" style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">
                                <?php echo $i; ?>
                            </a>
                        <?php endif; ?>
                    <?php endfor; ?>
                    
                    <?php if($end_page < $total_pages): ?>
                        <?php if($end_page < $total_pages - 1): ?>
                            <span style="padding: 0 0.25rem; color: var(--text-light);">...</span>
                        <?php endif; ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $total_pages;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.25rem 0.5rem; font-size: 0.85rem;">
                            <?php echo $total_pages; ?>
                        </a>
                    <?php endif; ?>
                    
                    <!-- Bouton Suivant -->
                    <?php if($page < $total_pages): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page + 1;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.25rem 0.75rem; font-size: 0.85rem;">
                            <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
        
        <!-- Filtres -->
        <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
            <form method="GET" action="" style="display: flex; gap: 1rem; align-items: end;">
                <!-- Garder le paramètre page dans le formulaire -->
                <?php if(isset($_GET['page'])): ?>
                    <input type="hidden" name="page" value="1">
                <?php endif; ?>
                
                <div class="form-group" style="flex: 1; margin: 0;">
                    <label for="statut">Filtrer par statut</label>
                    <select name="statut" id="statut" class="form-control">
                        <option value="">Tous les statuts</option>
                        <option value="disponible" <?php echo $statut_filter == 'disponible' ? 'selected' : ''; ?>>Disponible</option>
                        <option value="vendu" <?php echo $statut_filter == 'vendu' ? 'selected' : ''; ?>>Vendu</option>
                        <option value="loué" <?php echo $statut_filter == 'loué' ? 'selected' : ''; ?>>Loué</option>
                        <option value="en attente" <?php echo $statut_filter == 'en attente' ? 'selected' : ''; ?>>En attente</option>
                        <option value="archivé" <?php echo $statut_filter == 'archivé' ? 'selected' : ''; ?>>Archivé</option>
                    </select>
                </div>
                
                <div class="form-group" style="flex: 1; margin: 0;">
                    <label for="type">Filtrer par type</label>
                    <select name="type" id="type" class="form-control">
                        <option value="">Tous les types</option>
                        <option value="vente" <?php echo $type_filter == 'vente' ? 'selected' : ''; ?>>Vente</option>
                        <option value="location" <?php echo $type_filter == 'location' ? 'selected' : ''; ?>>Location</option>
                        <option value="vacation" <?php echo $type_filter == 'vacation' ? 'selected' : ''; ?>>Vacation</option>
                    </select>
                </div>
                
                <button type="submit" class="btn btn-primary">
                    <i class="fas fa-filter"></i> Filtrer
                </button>
                
                <a href="mes-biens.php" class="btn btn-outline">
                    <i class="fas fa-redo"></i> Réinitialiser
                </a>
            </form>
        </div>
        
        <!-- Liste des Biens -->
        <?php if(count($mes_biens) > 0): ?>
            <div style="background: white; border-radius: 12px; box-shadow: var(--shadow); overflow: hidden;">
                <table style="width: 100%; border-collapse: collapse;">
                    <thead>
                        <tr style="background: var(--primary-color); color: white;">
                            <th style="padding: 1rem; text-align: left;">Bien</th>
                            <th style="padding: 1rem; text-align: left;">Type</th>
                            <th style="padding: 1rem; text-align: left;">Prix</th>
                            <th style="padding: 1rem; text-align: center;">Vues</th>
                            <th style="padding: 1rem; text-align: center;">Favoris</th>
                            <th style="padding: 1rem; text-align: center;">Visites</th>
                            <th style="padding: 1rem; text-align: center;">Messages</th>
                            <th style="padding: 1rem; text-align: center;">Statut</th>
                            <th style="padding: 1rem; text-align: center;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach($mes_biens as $bien): ?>
                            <tr style="border-bottom: 1px solid var(--border-color);">
                                <td style="padding: 1rem;">
                                    <div style="display: flex; gap: 1rem; align-items: center;">
                                        <img src="<?php echo $bien['url_media'] ? '../../' . $bien['url_media'] : '../../assets/images/placeholder.jpg'; ?>" 
                                             alt="<?php echo e($bien['titre']); ?>"
                                             style="width: 80px; height: 60px; object-fit: cover; border-radius: 8px;">
                                        <div>
                                            <strong style="display: block; margin-bottom: 0.25rem;">
                                                <?php echo e($bien['titre']); ?>
                                            </strong>
                                            <small style="color: var(--text-light);">
                                                <i class="fas fa-map-marker-alt"></i> 
                                                <?php echo e($bien['nom_quartier'] . ', ' . $bien['nom_commune']); ?>
                                            </small>
                                        </div>
                                    </div>
                                </td>
                                <td style="padding: 1rem;">
                                    <span style="background: var(--bg-light); padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.85rem;">
                                        <?php echo ucfirst($bien['type_transaction']); ?>
                                    </span>
                                </td>
                                <td style="padding: 1rem;">
                                    <strong style="color: var(--primary-color);">
                                        <?php echo formatPrice($bien['prix']); ?>
                                    </strong>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <i class="fas fa-eye"></i> <?php echo $bien['vue_count']; ?>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <i class="fas fa-heart" style="color: var(--danger);"></i> <?php echo $bien['nb_favoris']; ?>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <i class="fas fa-calendar"></i> <?php echo $bien['nb_visites']; ?>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <i class="fas fa-envelope"></i> <?php echo $bien['nb_messages']; ?>
                                </td>
                                <td style="padding: 1rem; text-align: center;">
                                    <span style="padding: 0.25rem 0.75rem; border-radius: 20px; font-size: 0.8rem; color: white;
                                                 background: <?php 
                                                     echo $bien['statut'] == 'disponible' ? 'var(--success)' : 
                                                         ($bien['statut'] == 'vendu' || $bien['statut'] == 'loué' ? 'var(--info)' : 
                                                         ($bien['statut'] == 'en attente' ? 'var(--warning)' : 'var(--text-light)')); 
                                                 ?>;">
                                        <?php echo ucfirst($bien['statut']); ?>
                                    </span>
                                </td>
                                <td style="padding: 1rem;">
                                    <div style="display: flex; gap: 0.5rem; justify-content: center;">
                                        <a href="detail.php?id=<?php echo $bien['id_bien']; ?>" 
                                           class="btn btn-outline" style="padding: 0.5rem 0.75rem; font-size: 0.85rem;"
                                           title="Voir">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="mes-biens.php?id=<?php echo $bien['id_bien']; ?>" 
                                           class="btn btn-primary" style="padding: 0.5rem 0.75rem; font-size: 0.85rem;"
                                           title="Modifier">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="?delete=<?php echo $bien['id_bien']; ?>" 
                                           class="btn btn-danger" style="padding: 0.5rem 0.75rem; font-size: 0.85rem;"
                                           onclick="return confirm('Êtes-vous sûr de vouloir supprimer ce bien ?')"
                                           title="Supprimer">
                                            <i class="fas fa-trash"></i>
                                        </a>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            
            <!-- Pagination en bas -->
            <?php if($total_pages > 1 && count($mes_biens) > 0): ?>
                <div style="background: white; padding: 1rem 1.5rem; border-radius: 12px; box-shadow: var(--shadow); 
                            margin-top: 1.5rem; display: flex; justify-content: center; align-items: center; gap: 0.5rem;">
                    <?php if($page > 1): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page - 1;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                            <i class="fas fa-chevron-left"></i> Précédent
                        </a>
                    <?php endif; ?>
                    
                    <span style="color: var(--text-light); font-size: 0.9rem;">
                        Page <?php echo $page; ?> sur <?php echo $total_pages; ?>
                    </span>
                    
                    <?php if($page < $total_pages): ?>
                        <a href="?<?php 
                            $params = $_GET;
                            $params['page'] = $page + 1;
                            echo http_build_query($params);
                        ?>" class="btn btn-outline" style="padding: 0.5rem 1rem;">
                            Suivant <i class="fas fa-chevron-right"></i>
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
            
        <?php else: ?>
            <div style="background: white; padding: 4rem 2rem; border-radius: 12px; box-shadow: var(--shadow); text-align: center;">
                <i class="fas fa-home" style="font-size: 4rem; color: var(--text-light); margin-bottom: 1rem; opacity: 0.3;"></i>
                <h3 style="color: var(--text-light); margin-bottom: 1rem;">Aucun bien trouvé</h3>
                <p style="color: var(--text-light); margin-bottom: 2rem;">
                    <?php if($statut_filter || $type_filter): ?>
                        Aucun bien ne correspond à vos filtres
                    <?php else: ?>
                        <?php echo $user_role == 'agent' ? 
                            'Vous n\'avez pas encore de biens assignés ou vos clients n\'ont pas publié de biens.' : 
                            'Vous n\'avez pas encore publié de bien'; ?>
                    <?php endif; ?>
                </p>
                <a href="publier.php" class="btn btn-primary">
                    <i class="fas fa-plus-circle"></i> Publier un bien
                </a>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</div>

<?php if($is_edit_mode): ?>
<script>
// Charger la catégorie et le type actuels
window.addEventListener('DOMContentLoaded', function() {
    // Charger les types de la catégorie actuelle
    <?php
    $cat_query = "SELECT id_categorie FROM Type WHERE id_type = :type_id";
    $stmt_cat = $db->prepare($cat_query);
    $stmt_cat->bindParam(':type_id', $bien['id_type']);
    $stmt_cat->execute();
    $cat_result = $stmt_cat->fetch();
    ?>
    
    <?php if($cat_result): ?>
        document.getElementById('categorie').value = <?php echo $cat_result['id_categorie']; ?>;
        loadTypes(<?php echo $cat_result['id_categorie']; ?>).then(() => {
            document.getElementById('type').value = <?php echo $bien['id_type']; ?>;
        });
    <?php endif; ?>
    
    // Charger la localisation
    <?php if($bien_full['id_region']): ?>
        loadProvinces(<?php echo $bien_full['id_region']; ?>, 'province').then(() => {
            document.getElementById('province').value = <?php echo $bien_full['id_province']; ?>;
            loadCommunes(<?php echo $bien_full['id_province']; ?>, 'commune').then(() => {
                document.getElementById('commune').value = <?php echo $bien_full['id_commune']; ?>;
                loadQuartiers(<?php echo $bien_full['id_commune']; ?>, 'quartier').then(() => {
                    document.getElementById('quartier').value = <?php echo $bien['id_quartier']; ?>;
                });
            });
        });
    <?php endif; ?>
});

async function loadTypes(categorieId) {
    if(!categorieId) return;
    
    try {
        const response = await fetch(`../../api/types.php?categorie_id=${categorieId}`);
        const types = await response.json();
        
        const select = document.getElementById('type');
        select.innerHTML = '<option value="" disabled selected>Sélectionnez un type</option>';
        
        types.forEach(type => {
            const option = document.createElement('option');
            option.value = type.id_type;
            option.textContent = type.nom_type;
            select.appendChild(option);
        });
    } catch(error) {
        console.error('Erreur types', error);
    }
}

// Fonctions pour charger les localisations
async function loadProvinces(regionId, targetId) {
    if(!regionId) return;
    try {
        const response = await fetch(`../../api/provinces.php?region_id=${regionId}`);
        const provinces = await response.json();
        
        const select = document.getElementById(targetId);
        select.innerHTML = '<option value="" disabled selected >Sélectionnez une province</option>';
        
        provinces.forEach(province => {
            const option = document.createElement('option');
            option.value = province.id_province;
            option.textContent = province.nom_province;
            select.appendChild(option);
        });
    } catch(error) {
        console.error('Erreur provinces', error);
    }
}

async function loadCommunes(provinceId, targetId) {
    if(!provinceId) return;
    try {
        const response = await fetch(`../../api/communes.php?province_id=${provinceId}`);
        const communes = await response.json();
        
        const select = document.getElementById(targetId);
        select.innerHTML = '<option value="" disabled selected>Sélectionnez une commune</option>';
        
        communes.forEach(commune => {
            const option = document.createElement('option');
            option.value = commune.id_commune;
            option.textContent = commune.nom_commune;
            select.appendChild(option);
        });
    } catch(error) {
        console.error('Erreur communes', error);
    }
}

async function loadQuartiers(communeId, targetId) {
    if(!communeId) return;
    try {
        const response = await fetch(`../../api/quartiers.php?commune_id=${communeId}`);
        const quartiers = await response.json();
        
        const select = document.getElementById(targetId);
        select.innerHTML = '<option value="" disabled selected>Sélectionnez un quartier</option>';
        
        quartiers.forEach(quartier => {
            const option = document.createElement('option');
            option.value = quartier.id_quartier;
            option.textContent = quartier.nom_quartier;
            select.appendChild(option);
        });
    } catch(error) {
        console.error('Erreur quartiers', error);
    }
}

// Validation du formulaire
document.querySelector('form').addEventListener('submit', function(e) {
    const titre = document.getElementById('titre').value.trim();
    const description = document.getElementById('description').value.trim();
    const prix = document.getElementById('prix').value;
    const categorie = document.getElementById('categorie').value;
    const type = document.getElementById('type').value;
    
    if(!titre || titre.length < 5) {
        alert('Le titre doit contenir au moins 5 caractères');
        e.preventDefault();
        return;
    }
    
    if(!description || description.length < 20) {
        alert('La description doit contenir au moins 20 caractères');
        e.preventDefault();
        return;
    }
    
    if(!prix || prix <= 0) {
        alert('Le prix doit être supérieur à 0');
        e.preventDefault();
        return;
    }
    
    if(!categorie) {
        alert('Veuillez sélectionner une catégorie');
        e.preventDefault();
        return;
    }
    
    if(!type) {
        alert('Veuillez sélectionner un type de bien');
        e.preventDefault();
        return;
    }
    
    // Validation des images
    const fileInput = document.getElementById('images');
    if(fileInput.files.length > 0) {
        const maxSize = 5 * 1024 * 1024; // 5MB
        const allowedTypes = ['image/jpeg', 'image/png', 'image/jpg', 'image/gif'];
        
        for(let i = 0; i < fileInput.files.length; i++) {
            const file = fileInput.files[i];
            
            if(file.size > maxSize) {
                alert(`L'image "${file.name}" dépasse la taille maximale de 5MB`);
                e.preventDefault();
                return;
            }
            
            if(!allowedTypes.includes(file.type)) {
                alert(`Le format de "${file.name}" n'est pas supporté. Utilisez JPG, PNG ou GIF`);
                e.preventDefault();
                return;
            }
        }
    }
});

// Afficher un aperçu des images sélectionnées
document.getElementById('images').addEventListener('change', function(e) {
    const previewContainer = document.getElementById('image-preview');
    if(!previewContainer) {
        // Créer le conteneur d'aperçu s'il n'existe pas
        const container = document.createElement('div');
        container.id = 'image-preview';
        container.style.display = 'grid';
        container.style.gridTemplateColumns = 'repeat(auto-fill, minmax(150px, 1fr))';
        container.style.gap = '1rem';
        container.style.marginTop = '1rem';
        
        const parent = e.target.parentNode;
        parent.appendChild(container);
    } else {
        previewContainer.innerHTML = '';
    }
    
    const files = e.target.files;
    for(let i = 0; i < files.length; i++) {
        const file = files[i];
        
        if(file.type.startsWith('image/')) {
            const reader = new FileReader();
            
            reader.onload = function(e) {
                const imgContainer = document.createElement('div');
                imgContainer.style.position = 'relative';
                imgContainer.style.border = '1px solid var(--border-color)';
                imgContainer.style.borderRadius = '8px';
                imgContainer.style.overflow = 'hidden';
                imgContainer.style.padding = '0.5rem';
                
                const img = document.createElement('img');
                img.src = e.target.result;
                img.style.width = '100%';
                img.style.height = '100px';
                img.style.objectFit = 'cover';
                img.style.borderRadius = '4px';
                
                const fileName = document.createElement('div');
                fileName.style.fontSize = '0.8rem';
                fileName.style.color = 'var(--text-light)';
                fileName.style.textAlign = 'center';
                fileName.style.marginTop = '0.5rem';
                fileName.textContent = file.name.length > 15 ? 
                    file.name.substring(0, 15) + '...' : file.name;
                
                imgContainer.appendChild(img);
                imgContainer.appendChild(fileName);
                
                previewContainer.appendChild(imgContainer);
            }
            
            reader.readAsDataURL(file);
        }
    }
});
</script>
<?php endif; ?>

<?php require_once '../../includes/footer.php'; ?>