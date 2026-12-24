<?php
$page_title = "Publier un bien";
require_once '../../includes/header.php';

if(!isLoggedIn()) {
    setFlash('danger', 'Vous devez être connecté pour publier un bien');
    redirect('../auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

$error = '';
$success = '';

// Récupérer les données pour les formulaires
$query_categories = "SELECT * FROM Categorie ORDER BY nom_categorie";
$stmt_cat = $db->prepare($query_categories);
$stmt_cat->execute();
$categories = $stmt_cat->fetchAll();

$query_regions = "SELECT * FROM Region ORDER BY nom_region";
$stmt_reg = $db->prepare($query_regions);
$stmt_reg->execute();
$regions = $stmt_reg->fetchAll();

// Traitement du formulaire
if($_SERVER['REQUEST_METHOD'] == 'POST') {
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
    $immatriculation = $_POST['immatriculation'] ?: null;
    $adresse_complete = $_POST['adresse_complete'] ?: null;
    
    // Validations
    if(empty($titre) || empty($description) || empty($prix) || empty($id_type)) {
        $error = "Veuillez remplir tous les champs obligatoires";
    } else {
        // Insérer le bien
        $insert_query = "INSERT INTO Bien 
                        (titre, description, surface, prix, type_transaction, etat, 
                         nb_chambres, nb_salles_bain, annee_construction, meuble, 
                         id_type, id_utilisateur, id_quartier, immatriculation, 
                         adresse_complete, statut)
                        VALUES 
                        (:titre, :description, :surface, :prix, :type_transaction, :etat,
                         :nb_chambres, :nb_salles_bain, :annee_construction, :meuble,
                         :id_type, :id_utilisateur, :id_quartier, :immatriculation,
                         :adresse_complete, 'disponible')";
        
        $insert_stmt = $db->prepare($insert_query);
        $insert_stmt->bindParam(':titre', $titre);
        $insert_stmt->bindParam(':description', $description);
        $insert_stmt->bindParam(':surface', $surface);
        $insert_stmt->bindParam(':prix', $prix);
        $insert_stmt->bindParam(':type_transaction', $type_transaction);
        $insert_stmt->bindParam(':etat', $etat);
        $insert_stmt->bindParam(':nb_chambres', $nb_chambres);
        $insert_stmt->bindParam(':nb_salles_bain', $nb_salles_bain);
        $insert_stmt->bindParam(':annee_construction', $annee_construction);
        $insert_stmt->bindParam(':meuble', $meuble);
        $insert_stmt->bindParam(':id_type', $id_type);
        $insert_stmt->bindParam(':id_utilisateur', $_SESSION['user_id']);
        $insert_stmt->bindParam(':id_quartier', $id_quartier);
        $insert_stmt->bindParam(':immatriculation', $immatriculation);
        $insert_stmt->bindParam(':adresse_complete', $adresse_complete);
        
        if($insert_stmt->execute()) {
            $bien_id = $db->lastInsertId();
            
            // Gestion des images uploadées
            if(isset($_FILES['images']) && count($_FILES['images']['name']) > 0) {
                $upload_dir = "../../assets/images/biens/";
                if(!file_exists($upload_dir)) {
                    mkdir($upload_dir, 0777, true);
                }
                
                for($i = 0; $i < count($_FILES['images']['name']); $i++) {
                    if($_FILES['images']['error'][$i] == 0) {
                        $file_ext = pathinfo($_FILES['images']['name'][$i], PATHINFO_EXTENSION);
                        $new_filename = uniqid() . '.' . $file_ext;
                        $target_path = $upload_dir . $new_filename;
                        
                        if(move_uploaded_file($_FILES['images']['tmp_name'][$i], $target_path)) {
                            $url_media = 'assets/images/biens/' . $new_filename;
                            $is_principal = ($i == 0) ? 1 : 0;
                            
                            $insert_media = "INSERT INTO Media (id_bien, url_media, type_media, ordre, is_principal)
                                           VALUES (:bien_id, :url_media, 'photo', :ordre, :is_principal)";
                            $stmt_media = $db->prepare($insert_media);
                            $stmt_media->bindParam(':bien_id', $bien_id);
                            $stmt_media->bindParam(':url_media', $url_media);
                            $stmt_media->bindParam(':ordre', $i);
                            $stmt_media->bindParam(':is_principal', $is_principal);
                            $stmt_media->execute();
                        }
                    }
                }
            }
            
            setFlash('success', 'Votre bien a été publié avec succès !');
            redirect('./detail.php?id=' . $bien_id);
        } else {
            $error = "Erreur lors de la publication. Veuillez réessayer.";
        }
    }
}
?>

<div class="container" style="max-width: 900px; margin-top: 2rem; margin-bottom: 4rem;">
    <div style="background: white; padding: 3rem; border-radius: 12px; box-shadow: var(--shadow-hover);">
        <h1 class="text-center" style="margin-bottom: 2rem; color: var(--primary-color);">
            <i class="fas fa-plus-circle"></i> Publier un Bien
        </h1>
        
        <?php if($error): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
            </div>
        <?php endif; ?>
        
        <form method="POST" action="" enctype="multipart/form-data" id="publishForm">
            <!-- Informations Principales -->
            <h3 style="margin-bottom: 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
                <i class="fas fa-info-circle"></i> Informations Principales
            </h3>
            
            <div class="form-group">
                <label for="titre">Titre de l'annonce *</label>
                <input type="text" id="titre" name="titre" class="form-control" required 
                       placeholder="Ex: Bel appartement F3 avec vue sur mer">
            </div>
            
            <div class="form-group">
                <label for="description">Description détaillée *</label>
                <textarea id="description" name="description" class="form-control" required 
                          rows="6" placeholder="Décrivez votre bien en détail..."></textarea>
            </div>
            
            <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 1rem;">
                <div class="form-group">
                    <label for="type_transaction">Type de transaction *</label>
                    <select id="type_transaction" name="type_transaction" class="form-control" required>
                        <option value="vente">Vente</option>
                        <option value="location">Location</option>
                        <option value="vacation">Vacation</option>
                    </select>
                </div>
                
                <div class="form-group">
                    <label for="prix">Prix (DH) *</label>
                    <input type="number" id="prix" name="prix" class="form-control" required 
                           placeholder="Prix en DH" min="0">
                </div>
                
                <div class="form-group">
                    <label for="surface">Surface (m²)</label>
                    <input type="number" id="surface" name="surface" class="form-control" 
                           placeholder="Surface" min="0" step="0.01">
                </div>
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
                        <option value="" disabled selected>Sélectionnez d'abord une catégorie</option>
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
                           min="0" value="0">
                </div>
                
                <div class="form-group">
                    <label for="nb_salles_bain">Salles de bain</label>
                    <input type="number" id="nb_salles_bain" name="nb_salles_bain" class="form-control" 
                           min="0" value="0">
                </div>
                
                <div class="form-group">
                    <label for="annee_construction">Année</label>
                    <input type="number" id="annee_construction" name="annee_construction" class="form-control" 
                           min="1900" max="2025" placeholder="YYYY">
                </div>
                
                <div class="form-group">
                    <label for="etat">État</label>
                    <select id="etat" name="etat" class="form-control">
                        <option value="Bon état">Bon état</option>
                        <option value="Neuf">Neuf</option>
                        <option value="Excellent">Excellent</option>
                        <option value="Rénové">Rénové</option>
                        <option value="Luxe">Luxe</option>
                        <option value="Nu">Nu</option>
                    </select>
                </div>
            </div>
            
            <div class="form-group">
                <label style="display: flex; align-items: center; gap: 0.5rem; cursor: pointer;">
                    <input type="checkbox" name="meuble" id="meuble">
                    <span>Bien meublé</span>
                </label>
            </div>
            
            <div class="form-group">
                <label for="immatriculation">Immatriculation cadastrale</label>
                <input type="text" id="immatriculation" name="immatriculation" class="form-control" 
                       placeholder="Numéro d'immatriculation (optionnel)">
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
                            <option value="<?php echo $region['id_region']; ?>">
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
                       placeholder="Numéro, rue, avenue...">
            </div>
            
            <!-- Photos -->
            <h3 style="margin: 2rem 0 1.5rem; color: var(--primary-color); border-bottom: 2px solid var(--primary-color); padding-bottom: 0.5rem;">
                <i class="fas fa-camera"></i> Photos
            </h3>
            
            <div class="form-group">
                <label for="images">Ajouter des photos (la première sera la photo principale)</label>
                <input type="file" id="images" name="images[]" class="form-control" 
                       accept="image/*" multiple>
                <p style="font-size: 0.85rem; color: var(--text-light); margin-top: 0.5rem;">
                    Formats acceptés : JPG, PNG, GIF. Maximum 5MB par image.
                </p>
            </div>
            
            <div id="imagePreview" style="display: grid; grid-template-columns: repeat(auto-fill, minmax(150px, 1fr)); gap: 1rem; margin-top: 1rem;">
            </div>
            
            <!-- Boutons -->
            <div style="display: flex; gap: 1rem; margin-top: 2rem; padding-top: 2rem; border-top: 1px solid var(--border-color);">
                <button type="submit" class="btn btn-primary" style="flex: 1;">
                    <i class="fas fa-check"></i> Publier le bien
                </button>
                <a href="../dashboard/<?php echo $_SESSION['role']; ?>.php" 
                   class="btn btn-outline" style="flex: 1; text-align: center;">
                    <i class="fas fa-times"></i> Annuler
                </a>
            </div>
        </form>
    </div>
</div>

<script>
// Chargement des types selon la catégorie
async function loadTypes(categorieId) {
    if(!categorieId) {
        document.getElementById('type').innerHTML = '<option value="" disabled selected>Sélectionnez d\'abord une catégorie</option>';
        return;
    }
    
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
        console.error('Erreur lors du chargement des types', error);
    }
}

// Prévisualisation des images
document.getElementById('images').addEventListener('change', function(e) {
    const preview = document.getElementById('imagePreview');
    preview.innerHTML = '';
    
    const files = Array.from(e.target.files);
    files.forEach((file, index) => {
        const reader = new FileReader();
        reader.onload = function(event) {
            const div = document.createElement('div');
            div.style.position = 'relative';
            div.innerHTML = `
                <img src="${event.target.result}" style="width: 100%; height: 150px; object-fit: cover; border-radius: 8px;">
                ${index === 0 ? '<span style="position: absolute; top: 5px; left: 5px; background: var(--primary-color); color: white; padding: 2px 8px; border-radius: 4px; font-size: 0.75rem;">Principale</span>' : ''}
            `;
            preview.appendChild(div);
        };
        reader.readAsDataURL(file);
    });
});
</script>

<?php require_once '../../includes/footer.php'; ?>