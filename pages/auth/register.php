<?php
$page_title = "Inscription";
require_once '../../includes/header.php';

// Si déjà connecté, rediriger
if(isLoggedIn()) {
    redirect('../dashboard/' . $_SESSION['role'] . '.php');
}

$error = '';
$success = '';

// Connexion base de données
$database = new Database();
$db = $database->getConnection();

// Récupérer les régions pour le formulaire
$query_regions = "SELECT * FROM Region ORDER BY nom_region";
$stmt_regions = $db->prepare($query_regions);
$stmt_regions->execute();
$regions = $stmt_regions->fetchAll();

// Traitement du formulaire
if($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nom = trim($_POST['nom']);
    $prenom = trim($_POST['prenom']);
    $email = trim($_POST['email']);
    $telephone = trim($_POST['telephone']);
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];
    $role = $_POST['role'];
    $id_quartier = $_POST['quartier'] ?: null;
    
    // Validations
    if(empty($nom) || empty($prenom) || empty($email) || empty($password)) {
        $error = "Veuillez remplir tous les champs obligatoires";
    } elseif(!isValidEmail($email)) {
        $error = "Email invalide";
    } elseif(strlen($password) < 6) {
        $error = "Le mot de passe doit contenir au moins 6 caractères";
    } elseif($password !== $confirm_password) {
        $error = "Les mots de passe ne correspondent pas";
    } else {
        // Vérifier si l'email existe déjà
        $check_query = "SELECT id_utilisateur FROM Utilisateur WHERE email = :email";
        $check_stmt = $db->prepare($check_query);
        $check_stmt->bindParam(':email', $email);
        $check_stmt->execute();
        
        if($check_stmt->rowCount() > 0) {
            $error = "Cet email est déjà utilisé";
        } else {
            // Insérer le nouvel utilisateur
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            $insert_query = "INSERT INTO Utilisateur 
                           (nom, prenom, email, mot_de_passe, role, num_telephone, id_quartier, actif, verified) 
                           VALUES 
                           (:nom, :prenom, :email, :password, :role, :telephone, :quartier, 1, 0)";
            
            $insert_stmt = $db->prepare($insert_query);
            $insert_stmt->bindParam(':nom', $nom);
            $insert_stmt->bindParam(':prenom', $prenom);
            $insert_stmt->bindParam(':email', $email);
            $insert_stmt->bindParam(':password', $hashed_password);
            $insert_stmt->bindParam(':role', $role);
            $insert_stmt->bindParam(':telephone', $telephone);
            $insert_stmt->bindParam(':quartier', $id_quartier);
            
            if($insert_stmt->execute()) {
                setFlash('success', 'Inscription réussie ! Vous pouvez maintenant vous connecter.');
                redirect('../auth/login.php');
            } else {
                $error = "Erreur lors de l'inscription. Veuillez réessayer.";
            }
        }
    }
}
?>

<div class="container" style="max-width: 600px; margin-top: 4rem; margin-bottom: 4rem;">
    <div style="background: white; padding: 3rem; border-radius: 12px; box-shadow: var(--shadow-hover);">
        <h1 class="text-center" style="margin-bottom: 2rem; color: var(--primary-color);">
            <i class="fas fa-user-plus"></i> Inscription
        </h1>
        
        <?php if($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" id="registerForm">
            <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 1rem;">
                <div class="form-group">
                    <label for="nom">
                        <i class="fas fa-user"></i> Nom *
                    </label>
                    <input type="text" id="nom" name="nom" class="form-control" required 
                           value="<?php echo isset($_POST['nom']) ? e($_POST['nom']) : ''; ?>">
                </div>
                
                <div class="form-group">
                    <label for="prenom">
                        <i class="fas fa-user"></i> Prénom *
                    </label>
                    <input type="text" id="prenom" name="prenom" class="form-control" required
                           value="<?php echo isset($_POST['prenom']) ? e($_POST['prenom']) : ''; ?>">
                </div>
            </div>
            
            <div class="form-group">
                <label for="email">
                    <i class="fas fa-envelope"></i> Email *
                </label>
                <input type="email" id="email" name="email" class="form-control" required
                       value="<?php echo isset($_POST['email']) ? e($_POST['email']) : ''; ?>">
            </div>
            
            <div class="form-group">
                <label for="telephone">
                    <i class="fas fa-phone"></i> Téléphone
                </label>
                <input type="tel" id="telephone" name="telephone" class="form-control"
                       placeholder="06XXXXXXXX"
                       value="<?php echo isset($_POST['telephone']) ? e($_POST['telephone']) : ''; ?>">
            </div>
            
            <div class="form-group">
                <label for="role">
                    <i class="fas fa-user-tag"></i> Type de compte *
                </label>
                <select id="role" name="role" class="form-control" required>
                    <option value="client" <?php echo (isset($_POST['role']) && $_POST['role'] == 'client') ? 'selected' : ''; ?>>
                        Client (Acheteur/Locataire)
                    </option>
                    <option value="agent" <?php echo (isset($_POST['role']) && $_POST['role'] == 'agent') ? 'selected' : ''; ?>>
                        Agent Immobilier
                    </option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="region">
                    <i class="fas fa-map-marker-alt"></i> Région
                </label>
                <select id="region" name="region" class="form-control" 
                        onchange="loadProvinces(this.value, 'province')">
                    <option value="" disabled selected>Sélectionnez une région</option>
                    <?php foreach($regions as $region): ?>
                        <option value="<?php echo $region['id_region']; ?>">
                            <?php echo e($region['nom_region']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label for="province">
                    <i class="fas fa-map"></i> Province
                </label>
                <select id="province" name="province" class="form-control"
                        onchange="loadCommunes(this.value, 'commune')">
                    <option value="" disabled selected>Sélectionnez d'abord une région</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="commune">
                    <i class="fas fa-city"></i> Commune
                </label>
                <select id="commune" name="commune" class="form-control"
                        onchange="loadQuartiers(this.value, 'quartier')">
                    <option value="" disabled selected>Sélectionnez d'abord une province</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="quartier">
                    <i class="fas fa-building"></i> Quartier
                </label>
                <select id="quartier" name="quartier" class="form-control">
                    <option value="" disabled selected>Sélectionnez d'abord une commune</option>
                </select>
            </div>
            
            <div class="form-group">
                <label for="password">
                    <i class="fas fa-lock"></i> Mot de passe *
                </label>
                <div style="position: relative;">
                    <input type="password" id="password" name="password" class="form-control" 
                           required minlength="6" placeholder="Minimum 6 caractères">
                    <i class="fas fa-eye" 
                       style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                              cursor: pointer; color: var(--text-light);"
                       onclick="togglePassword('password')"></i>
                </div>
            </div>
            
            <div class="form-group">
                <label for="confirm_password">
                    <i class="fas fa-lock"></i> Confirmer le mot de passe *
                </label>
                <div style="position: relative;">
                    <input type="password" id="confirm_password" name="confirm_password" 
                           class="form-control" required minlength="6">
                    <i class="fas fa-eye" 
                       style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                              cursor: pointer; color: var(--text-light);"
                       onclick="togglePassword('confirm_password')"></i>
                </div>
            </div>
            
            <div style="margin: 1.5rem 0;">
                <label style="display: flex; align-items: flex-start; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" required style="margin-top: 0.25rem;">
                    <span style="font-size: 0.9rem; color: var(--text-light);">
                        J'accepte les <a href="#" style="color: var(--primary-color);">conditions d'utilisation</a> 
                        et la <a href="#" style="color: var(--primary-color);">politique de confidentialité</a>
                    </span>
                </label>
            </div>
            
            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                <i class="fas fa-user-plus"></i> S'inscrire
            </button>
        </form>
        
        <div style="text-align: center; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--border-color);">
            <p style="color: var(--text-light);">
                Vous avez déjà un compte ?
                <a href="login.php" style="color: var(--primary-color); font-weight: 600;">
                    Connectez-vous
                </a>
            </p>
        </div>
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>