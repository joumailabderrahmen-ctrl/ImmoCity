<?php
$page_title = "Connexion";
require_once '../../includes/header.php';

// Si déjà connecté, rediriger
if (isLoggedIn()) {
    redirect('../dashboard/' . $_SESSION['role'] . '.php');
}

$error = '';

// Traitement du formulaire
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $email = trim($_POST['email']);
    $password = $_POST['password'];

    if (empty($email) || empty($password)) {
        $error = "Veuillez remplir tous les champs";
    } else {
        $database = new Database();
        $db = $database->getConnection();

        $query = "SELECT * FROM Utilisateur WHERE email = :email AND actif = 1";
        $stmt = $db->prepare($query);
        $stmt->bindParam(':email', $email);
        $stmt->execute();

        if ($stmt->rowCount() == 1) {
            $user = $stmt->fetch();

            // Vérifier le mot de passe
            if (password_verify(password: $password, hash: $user['mot_de_passe'])) {
                // Mettre à jour la dernière connexion
                $update = "UPDATE Utilisateur SET derniere_connexion = NOW() WHERE id_utilisateur = :id";
                $stmt_update = $db->prepare($update);
                $stmt_update->bindParam(':id', $user['id_utilisateur']);
                $stmt_update->execute();

                // Créer la session
                $_SESSION['user_id'] = $user['id_utilisateur'];
                $_SESSION['email'] = $user['email'];
                $_SESSION['nom'] = $user['nom'];
                $_SESSION['prenom'] = $user['prenom'];
                $_SESSION['role'] = $user['role'];
                $_SESSION['verified'] = $user['verified'];

                setFlash('success', 'Connexion réussie ! Bienvenue ' . $user['prenom']);

                // Redirection selon le rôle
                if ($user['role'] == 'admin') {
                    redirect('../dashboard/admin.php');
                } else {
                    redirect('../dashboard/' . $user['role'] . '.php');
                }
            } else {
                $error = "Email ou mot de passe incorrect";
            }
        } else {
            $error = "Email ou mot de passe incorrect";
        }
    }
}
?>

<div class="container" style="max-width: 500px; margin-top: 4rem; margin-bottom: 4rem;">
    <div style="background: white; padding: 3rem; border-radius: 12px; box-shadow: var(--shadow-hover);">
        <h1 class="text-center" style="margin-bottom: 2rem; color: var(--primary-color);">
            <i class="fas fa-sign-in-alt"></i> Connexion
        </h1>

        <?php if ($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>

        <form method="POST" action="">
            <div class="form-group">
                <label for="email">
                    <i class="fas fa-envelope"></i> Email
                </label>
                <input type="email" id="email" name="email" class="form-control" required placeholder="votre@email.com"
                    value="<?php echo isset($_POST['email']) ? e($_POST['email']) : ''; ?>">
            </div>

            <div class="form-group">
                <label for="password">
                    <i class="fas fa-lock"></i> Mot de passe
                </label>
                <div style="position: relative;">
                    <input type="password" id="password" name="password" class="form-control" required
                        placeholder="Votre mot de passe">
                    <i class="fas fa-eye" style="position: absolute; right: 15px; top: 50%; transform: translateY(-50%); 
                              cursor: pointer; color: var(--text-light);" onclick="togglePassword('password')"></i>
                </div>
            </div>

            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem;">
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="remember" style="cursor: pointer;">
                    <span style="font-size: 0.9rem;">Se souvenir de moi</span>
                </label>
                <a href="#" style="color: var(--primary-color); font-size: 0.9rem;">
                    Mot de passe oublié ?
                </a>
            </div>

            <button type="submit" class="btn btn-primary" style="width: 100%; padding: 1rem; font-size: 1.1rem;">
                <i class="fas fa-sign-in-alt"></i> Se Connecter
            </button>
        </form>

        <div
            style="text-align: center; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--border-color);">
            <p style="color: var(--text-light);">
                Vous n'avez pas de compte ?
                <a href="register.php" style="color: var(--primary-color); font-weight: 600;">
                    Inscrivez-vous
                </a>
            </p>
        </div>

        <!-- Comptes de démonstration
        <div style="margin-top: 2rem; padding: 1rem; background: var(--bg-light); border-radius: 8px;">
            <p style="font-size: 0.9rem; color: var(--text-light); margin-bottom: 0.5rem;">
                <strong>Comptes de test :</strong>
            </p>
            <p style="font-size: 0.85rem; color: var(--text-light); margin: 0.25rem 0;">
                👤 Client : jean.dupont@email.com / demo123
            </p>
            <p style="font-size: 0.85rem; color: var(--text-light); margin: 0.25rem 0;">
                🏢 Agent : karim@immocity.ma / demo123
            </p>
            <p style="font-size: 0.85rem; color: var(--text-light); margin: 0.25rem 0;">
                ⚙️ Admin : admin@immocity.ma / demo123
            </p>
        </div> -->
    </div>
</div>

<?php require_once '../../includes/footer.php'; ?>