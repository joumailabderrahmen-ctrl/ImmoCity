<?php
$page_title = "Modifier un bien";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('../auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'] ?? 'client'; // Rôle par défaut si non défini
$bien_id = $_GET['id'] ?? 0;

// LOGIQUE SELON LE RÔLE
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
    redirect('./liste.php');
}

// VÉRIFICATION DES DROITS SELON LE RÔLE
$can_edit = false;
$is_proprietaire = ($bien['id_utilisateur'] == $user_id);

switch($user_role) {
    case 'admin':
        // Admin peut tout modifier
        $can_edit = true;
        $message_role = "Vous modifiez ce bien en tant qu'administrateur";
        break;
        
    case 'agent':
        // Agent peut modifier ses propres biens + ceux de ses clients assignés
        if($bien['user_role'] == 'client') {
            // Vérifier si l'agent est assigné à ce client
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
            // Agent modifie son propre bien
            $can_edit = true;
            $message_role = "Vous modifiez votre propre bien";
        } else {
            $message_role = "Accès refusé : vous n'êtes pas le propriétaire";
        }
        break;
        
    case 'client':
        // Client ne peut modifier que ses propres biens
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
    redirect('./liste.php');
}

// Traitement du formulaire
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
    
    // Ajouter des champs spécifiques selon le rôle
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
    
    // Ajouter des champs spécifiques pour admin/agent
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
                        
                        // Déterminer l'ordre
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
        redirect('./modifier.php?id=' . $bien_id);
    }
}

// Définir image principale
if(isset($_GET['set_principal'])) {
    $media_id = $_GET['set_principal'];
    
    // Retirer le statut principal des autres
    $update_all = "UPDATE Media SET is_principal = 0 WHERE id_bien = :bien_id";
    $stmt_all = $db->prepare($update_all);
    $stmt_all->bindParam(':bien_id', $bien_id);
    $stmt_all->execute();
    
    // Définir la nouvelle principale
    $update_principal = "UPDATE Media SET is_principal = 1 WHERE id_media = :media_id";
    $stmt_prin = $db->prepare($update_principal);
    $stmt_prin->bindParam(':media_id', $media_id);
    
    if($stmt_prin->execute()) {
        setFlash('success', 'Image principale modifiée');
        redirect('./modifier.php?id=' . $bien_id);
    }
}

// Récupérer les catégories et régions
$query_categories = "SELECT * FROM Categorie ORDER BY nom_categorie";
$stmt_cat = $db->prepare($query_categories);
$stmt_cat->execute();
$categories = $stmt_cat->fetchAll();

$query_regions = "SELECT * FROM Region ORDER BY nom_region";
$stmt_reg = $db->prepare($query_regions);
$stmt_reg->execute();
$regions = $stmt_reg->fetchAll();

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

// Récupérer les infos sur le propriétaire pour l'agent
$proprietaire_info = null;
if($user_role == 'agent' && $bien['user_role'] == 'client') {
    $query_client = "SELECT nom, prenom, email, telephone FROM Utilisateur WHERE id_utilisateur = :user_id";
    $stmt_client = $db->prepare($query_client);
    $stmt_client->bindParam(':user_id', $bien['id_utilisateur']);
    $stmt_client->execute();
    $proprietaire_info = $stmt_client->fetch();
}
?>

<div class="container" style="max-width: 1200px; margin-top: 2rem; margin-bottom: 4rem;">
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
            <a href="detail.php?id=<?php echo $bien_id; ?>" class="btn btn-outline">
                <i class="fas fa-eye"></i> Voir l'annonce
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
                        <option value="" disabled selected>Sélectionnez une catégorie</option>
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
                        <option value="" disabled selected>Sélectionnez une région</option>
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
                        <option value="" disabled selected>Sélectionnez d'abord une région</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="commune">Commune</label>
                    <select id="commune" name="commune" class="form-control"
                            onchange="loadQuartiers(this.value, 'quartier')">
                        <option value="" disabled selected>Sélectionnez d'abord une province</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="quartier">Quartier</label>
                    <select id="quartier" name="quartier" class="form-control">
                        <option value="" disabled selected>Sélectionnez d'abord une commune</option>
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
            </div>
            
            <!-- Boutons -->
            <div style="display: flex; gap: 1rem; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--border-color);">
                <button type="submit" name="update_bien" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-save"></i> Enregistrer les modifications
                </button>
                <a href="detail.php?id=<?php echo $bien_id; ?>" 
                   class="btn btn-outline" style="flex: 1; text-align: center;">
                    <i class="fas fa-times"></i> Annuler
                </a>
            </div>
        </form>
    </div>
</div>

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

// Fonctions pour charger les localisations (à adapter selon vos API)
async function loadProvinces(regionId, targetId) {
    if(!regionId) return;
    try {
        const response = await fetch(`../../api/provinces.php?region_id=${regionId}`);
        const provinces = await response.json();
        
        const select = document.getElementById(targetId);
        select.innerHTML = '<option value="" disabled selected>Sélectionnez une province</option>';
        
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
</script>

<?php require_once '../../includes/footer.php'; ?>