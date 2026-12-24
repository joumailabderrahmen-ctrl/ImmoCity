<?php
$page_title = "Mon Profil";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté');
    redirect('../auth/login.php');
}

$database = new Database();
$db = $database->getConnection();
$user_id = $_SESSION['user_id'];

// Traitement du formulaire de modification
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $telephone = trim($_POST['num_telephone']);
    $description = trim($_POST['description']);
    $id_quartier = $_POST['quartier'] ?: null;
    
    // Upload photo de profil
    $photo_profil = null;
    if(isset($_FILES['photo_profil']) && $_FILES['photo_profil']['error'] == 0) {
        $upload_dir = "../../assets/images/profiles/";
        if(!file_exists($upload_dir)) {
            mkdir($upload_dir, 0777, true);
        }
        
        $file_ext = pathinfo($_FILES['photo_profil']['name'], PATHINFO_EXTENSION);
        $new_filename = 'profile_' . $user_id . '_' . time() . '.' . $file_ext;
        $target_path = $upload_dir . $new_filename;
        
        // Vérifier que c'est une image
        $check = getimagesize($_FILES['photo_profil']['tmp_name']);
        if($check !== false && $_FILES['photo_profil']['size'] <= 5000000) {
            if(move_uploaded_file($_FILES['photo_profil']['tmp_name'], $target_path)) {
                $photo_profil = 'assets/images/profiles/' . $new_filename;
            }
        }
    }
    
    // Mise à jour du profil
    if($photo_profil) {
        $update_query = "UPDATE Utilisateur 
                        SET nom = :nom, prenom = :prenom, email = :email, 
                            num_telephone = :telephone, description = :description,
                            id_quartier = :quartier, photo_profil = :photo
                        WHERE id_utilisateur = :user_id";
    } else {
        $update_query = "UPDATE Utilisateur 
                        SET nom = :nom, prenom = :prenom, email = :email, 
                            num_telephone = :telephone, description = :description,
                            id_quartier = :quartier
                        WHERE id_utilisateur = :user_id";
    }
    
    $stmt = $db->prepare($update_query);
    $stmt->bindParam(':nom', $nom);
    $stmt->bindParam(':prenom', $prenom);
    $stmt->bindParam(':email', $email);
    $stmt->bindParam(':telephone', $telephone);
    $stmt->bindParam(':description', $description);
    $stmt->bindParam(':quartier', $id_quartier);
    $stmt->bindParam(':user_id', $user_id);
    
    if($photo_profil) {
        $stmt->bindParam(':photo', $photo_profil);
    }
    
    if($stmt->execute()) {
        $_SESSION['nom'] = $nom;
        $_SESSION['prenom'] = $prenom;
        $_SESSION['email'] = $email;
        setFlash('success', 'Profil mis à jour avec succès');
        redirect('./index.php');
    }
}

// Traitement changement de mot de passe
if($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $current_password = $_POST['current_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    // Vérifier l'ancien mot de passe
    $check_query = "SELECT mot_de_passe FROM Utilisateur WHERE id_utilisateur = :user_id";
    $stmt_check = $db->prepare($check_query);
    $stmt_check->bindParam(':user_id', $user_id);
    $stmt_check->execute();
    $user = $stmt_check->fetch();
    
    if(password_verify($current_password, $user['mot_de_passe'])) {
        if($new_password === $confirm_password && strlen($new_password) >= 6) {
            $hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $update_pass = "UPDATE Utilisateur SET mot_de_passe = :password WHERE id_utilisateur = :user_id";
            $stmt_pass = $db->prepare($update_pass);
            $stmt_pass->bindParam(':password', $hashed);
            $stmt_pass->bindParam(':user_id', $user_id);
            
            if($stmt_pass->execute()) {
                setFlash('success', 'Mot de passe modifié avec succès');
                redirect('/pages/profil/index.php');
            }
        } else {
            $error_password = "Les nouveaux mots de passe ne correspondent pas ou sont trop courts";
        }
    } else {
        $error_password = "Mot de passe actuel incorrect";
    }
}

// Récupérer les infos utilisateur
$query = "SELECT u.*, q.nom_quartier, c.nom_commune, p.nom_province, r.nom_region,
                 q.id_commune, c.id_province, p.id_region
          FROM Utilisateur u
          LEFT JOIN Quartier q ON u.id_quartier = q.id_quartier
          LEFT JOIN Commune c ON q.id_commune = c.id_commune
          LEFT JOIN Province p ON c.id_province = p.id_province
          LEFT JOIN Region r ON p.id_region = r.id_region
          WHERE u.id_utilisateur = :user_id";
$stmt = $db->prepare($query);
$stmt->bindParam(':user_id', $user_id);
$stmt->execute();
$user = $stmt->fetch();

// Statistiques utilisateur
$stats_query = "SELECT 
    (SELECT COUNT(*) FROM Bien WHERE id_utilisateur = :user_id1) as total_biens,
    (SELECT COUNT(*) FROM Favoris WHERE id_utilisateur = :user_id2) as total_favoris,
    (SELECT COUNT(*) FROM Message WHERE id_destinataire = :user_id3) as total_messages,
    (SELECT COUNT(*) FROM Visite WHERE id_client = :user_id4) as total_visites";
$stmt_stats = $db->prepare($stats_query);
for($i = 1; $i <= 4; $i++) {
    $stmt_stats->bindParam(":user_id$i", $user_id);
}
$stmt_stats->execute();
$stats = $stmt_stats->fetch();

// Régions pour le formulaire
$query_regions = "SELECT * FROM Region ORDER BY nom_region";
$stmt_regions = $db->prepare($query_regions);
$stmt_regions->execute();
$regions = $stmt_regions->fetchAll();
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <h1 style="margin-bottom: 2rem;">
        <i class="fas fa-user-circle"></i> Mon Profil
    </h1>
    
    <div style="display: grid; grid-template-columns: 300px 1fr; gap: 2rem;">
        <!-- Sidebar Profil -->
        <div>
            <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); text-align: center;">
                <div style="position: relative; display: inline-block; margin-bottom: 1rem;">
                    <?php if($user['photo_profil']): ?>
                        <img src="../../<?php echo e($user['photo_profil']); ?>" 
                             alt="Photo de profil"
                             style="width: 150px; height: 150px; border-radius: 50%; object-fit: cover; border: 4px solid var(--primary-color);">
                    <?php else: ?>
                        <div style="width: 150px; height: 150px; border-radius: 50%; background: var(--primary-color); 
                                    color: white; display: flex; align-items: center; justify-content: center; 
                                    font-size: 3rem; font-weight: bold; border: 4px solid var(--primary-color);">
                            <?php echo getInitials($user['nom'], $user['prenom']); ?>
                        </div>
                    <?php endif; ?>
                </div>
                
                <h2 style="margin-bottom: 0.5rem;"><?php echo e($user['prenom'] . ' ' . $user['nom']); ?></h2>
                <p style="color: var(--text-light); margin-bottom: 0.5rem;">
                    <?php echo ucfirst($user['role']); ?>
                </p>
                
                <div style="display: flex; align-items: center; justify-content: center; gap: 0.5rem; margin-bottom: 1rem;">
                    <?php if($user['verified']): ?>
                        <span style="background: var(--success); color: white; padding: 0.25rem 0.75rem; 
                                     border-radius: 20px; font-size: 0.85rem;">
                            <i class="fas fa-check-circle"></i> Vérifié
                        </span>
                    <?php else: ?>
                        <span style="background: var(--warning); color: white; padding: 0.25rem 0.75rem; 
                                     border-radius: 20px; font-size: 0.85rem;">
                            <i class="fas fa-clock"></i> En attente
                        </span>
                    <?php endif; ?>
                </div>
                
                <p style="color: var(--text-light); font-size: 0.9rem; margin-bottom: 1rem;">
                    <i class="fas fa-calendar"></i> Membre depuis <?php echo formatDate($user['date_inscription']); ?>
                </p>
                
                <?php if($user['derniere_connexion']): ?>
                    <p style="color: var(--text-light); font-size: 0.85rem;">
                        Dernière connexion: <?php echo timeAgo($user['derniere_connexion']); ?>
                    </p>
                <?php endif; ?>
            </div>
            
            <!-- Statistiques -->
            <div style="background: white; padding: 1.5rem; border-radius: 12px; box-shadow: var(--shadow); margin-top: 1rem;">
                <h3 style="margin-bottom: 1rem; color: var(--primary-color);">
                    <i class="fas fa-chart-bar"></i> Mes Statistiques
                </h3>
                
                <div style="display: flex; justify-content: space-between; padding: 0.75rem 0; border-bottom: 1px solid var(--border-color);">
                    <span><i class="fas fa-home"></i> Biens</span>
                    <strong style="color: var(--primary-color);"><?php echo $stats['total_biens']; ?></strong>
                </div>
                
                <div style="display: flex; justify-content: space-between; padding: 0.75rem 0; border-bottom: 1px solid var(--border-color);">
                    <span><i class="fas fa-heart"></i> Favoris</span>
                    <strong style="color: var(--danger);"><?php echo $stats['total_favoris']; ?></strong>
                </div>
                
                <div style="display: flex; justify-content: space-between; padding: 0.75rem 0; border-bottom: 1px solid var(--border-color);">
                    <span><i class="fas fa-envelope"></i> Messages</span>
                    <strong style="color: var(--info);"><?php echo $stats['total_messages']; ?></strong>
                </div>
                
                <div style="display: flex; justify-content: space-between; padding: 0.75rem 0;">
                    <span><i class="fas fa-calendar"></i> Visites</span>
                    <strong style="color: var(--success);"><?php echo $stats['total_visites']; ?></strong>
                </div>
            </div>
        </div>
        
        <!-- Contenu Principal -->
        <div>
            <!-- Formulaire Modification Profil -->
            <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
                <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-edit"></i> Modifier mes Informations
                </h2>
                
                <form method="POST" action="" enctype="multipart/form-data">
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="nom">Nom *</label>
                            <input type="text" id="nom" name="nom" class="form-control" required
                                   value="<?php echo e($user['nom']); ?>">
                        </div>
                        
                        <div class="form-group">
                            <label for="prenom">Prénom *</label>
                            <input type="text" id="prenom" name="prenom" class="form-control" required
                                   value="<?php echo e($user['prenom']); ?>">
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" class="form-control" required
                               value="<?php echo e($user['email']); ?>">
                    </div>
                    
                    <div class="form-group">
                        <label for="num_telephone">Téléphone</label>
                        <input type="tel" id="num_telephone" name="num_telephone" class="form-control"
                               value="<?php echo e($user['num_telephone']); ?>"
                               placeholder="06XXXXXXXX">
                    </div>
                    
                    <?php if($user['role'] == 'agent'): ?>
                        <div class="form-group">
                            <label for="description">Description professionnelle</label>
                            <textarea id="description" name="description" class="form-control" rows="4"
                                      placeholder="Présentez-vous à vos clients..."><?php echo e($user['description']); ?></textarea>
                        </div>
                    <?php endif; ?>
                    
                    <div class="form-group">
                        <label for="photo_profil">Photo de profil</label>
                        <input type="file" id="photo_profil" name="photo_profil" class="form-control" accept="image/*">
                        <p style="font-size: 0.85rem; color: var(--text-light); margin-top: 0.5rem;">
                            Format accepté: JPG, PNG. Maximum 5MB.
                        </p>
                    </div>
                    
                    <h3 style="margin: 2rem 0 1rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
                        <i class="fas fa-map-marker-alt"></i> Localisation
                    </h3>
                    
                    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                        <div class="form-group">
                            <label for="region">Région</label>
                            <select id="region" name="region" class="form-control" 
                                    onchange="loadProvinces(this.value, 'province')">
                                <option value="" disabled selected>Sélectionnez une région</option>
                                <?php foreach($regions as $region): ?>
                                    <option value="<?php echo $region['id_region']; ?>"
                                            <?php echo ($user['id_region'] == $region['id_region']) ? 'selected' : ''; ?>>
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
                    
                    <button type="submit" name="update_profile" class="btn btn-primary" style="margin-top: 1rem;">
                        <i class="fas fa-save"></i> Enregistrer les modifications
                    </button>
                </form>
            </div>
            
            <!-- Changement de mot de passe -->
            <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
                <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                    <i class="fas fa-lock"></i> Changer mon Mot de Passe
                </h2>
                
                <?php if(isset($error_password)): ?>
                    <div class="alert alert-danger">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error_password; ?>
                    </div>
                <?php endif; ?>
                
                <form method="POST" action="">
                    <div class="form-group">
                        <label for="current_password">Mot de passe actuel *</label>
                        <div style="position: relative;">
                            <input type="password" id="current_password" name="current_password" 
                                   class="form-control" required>
                            <i class="fas fa-eye" 
                               style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                                      cursor: pointer; color: var(--text-light);"
                               onclick="togglePassword('current_password')"></i>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="new_password">Nouveau mot de passe * (min. 6 caractères)</label>
                        <div style="position: relative;">
                            <input type="password" id="new_password" name="new_password" 
                                   class="form-control" required minlength="6">
                            <i class="fas fa-eye" 
                               style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                                      cursor: pointer; color: var(--text-light);"
                               onclick="togglePassword('new_password')"></i>
                        </div>
                    </div>
                    
                    <div class="form-group">
                        <label for="confirm_password">Confirmer le nouveau mot de passe *</label>
                        <div style="position: relative;">
                            <input type="password" id="confirm_password" name="confirm_password" 
                                   class="form-control" required minlength="6">
                            <i class="fas fa-eye" 
                               style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                                      cursor: pointer; color: var(--text-light);"
                               onclick="togglePassword('confirm_password')"></i>
                        </div>
                    </div>
                    
                    <button type="submit" name="change_password" class="btn btn-success">
                        <i class="fas fa-key"></i> Changer le mot de passe
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
// Charger les provinces si une région est déjà sélectionnée
<?php if($user['id_region']): ?>
window.addEventListener('DOMContentLoaded', function() {
    loadProvinces(<?php echo $user['id_region']; ?>, 'province').then(() => {
        <?php if($user['id_province']): ?>
            document.getElementById('province').value = <?php echo $user['id_province']; ?>;
            loadCommunes(<?php echo $user['id_province']; ?>, 'commune').then(() => {
                <?php if($user['id_commune']): ?>
                    document.getElementById('commune').value = <?php echo $user['id_commune']; ?>;
                    loadQuartiers(<?php echo $user['id_commune']; ?>, 'quartier').then(() => {
                        <?php if($user['id_quartier']): ?>
                            document.getElementById('quartier').value = <?php echo $user['id_quartier']; ?>;
                        <?php endif; ?>
                    });
                <?php endif; ?>
            });
        <?php endif; ?>
    });
});
<?php endif; ?>
</script>

<?php require_once '../../includes/footer.php'; ?>