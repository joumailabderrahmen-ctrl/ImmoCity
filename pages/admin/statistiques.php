<?php
$page_title = "Statistiques Avancées";
require_once '../../includes/header.php';

if(!isLoggedIn() || !hasRole('admin')) {
    setFlash('danger', 'Accès non autorisé');
    redirect('/pages/auth/login.php');
}

$database = new Database();
$db = $database->getConnection();

// Période de statistiques
$periode = $_GET['periode'] ?? '30'; // Par défaut 30 derniers jours

// Calculer les dates
$date_debut = date('Y-m-d', strtotime("-$periode days"));
$date_fin = date('Y-m-d');

// ==================== STATISTIQUES GLOBALES ====================
$stats_global = "SELECT 
    (SELECT COUNT(*) FROM Utilisateur) as total_users,
    (SELECT COUNT(*) FROM Utilisateur WHERE date_inscription >= :date1) as nouveaux_users,
    (SELECT COUNT(*) FROM Bien) as total_biens,
    (SELECT COUNT(*) FROM Bien WHERE date_creation >= :date2) as nouveaux_biens,
    (SELECT COUNT(*) FROM Transaction) as total_transactions,
    (SELECT COUNT(*) FROM Transaction WHERE created_at >= :date3) as nouvelles_transactions,
    (SELECT SUM(prix_final) FROM Transaction WHERE statut = 'finalisée') as revenue_total,
    (SELECT SUM(prix_final) FROM Transaction WHERE statut = 'finalisée' AND created_at >= :date4) as revenue_periode,
    (SELECT SUM(vue_count) FROM Bien) as total_vues,
    (SELECT COUNT(*) FROM Message) as total_messages,
    (SELECT COUNT(*) FROM Visite) as total_visites,
    (SELECT COUNT(*) FROM Avis) as total_avis";

$stmt_global = $db->prepare($stats_global);
$stmt_global->bindParam(':date1', $date_debut);
$stmt_global->bindParam(':date2', $date_debut);
$stmt_global->bindParam(':date3', $date_debut);
$stmt_global->bindParam(':date4', $date_debut);
$stmt_global->execute();
$global = $stmt_global->fetch();

// ==================== STATISTIQUES PAR TYPE DE TRANSACTION ====================
$stats_types = "SELECT 
    type_transaction,
    COUNT(*) as nombre,
    AVG(prix) as prix_moyen,
    SUM(vue_count) as total_vues
    FROM Bien
    WHERE statut = 'disponible'
    GROUP BY type_transaction";
$stmt_types = $db->prepare($stats_types);
$stmt_types->execute();
$types_data = $stmt_types->fetchAll();

// ==================== STATISTIQUES PAR CATÉGORIE ====================
$stats_categories = "SELECT 
    c.nom_categorie,
    COUNT(b.id_bien) as nombre_biens,
    AVG(b.prix) as prix_moyen,
    SUM(b.vue_count) as total_vues
    FROM Categorie c
    LEFT JOIN Type t ON c.id_categorie = t.id_categorie
    LEFT JOIN Bien b ON t.id_type = b.id_type
    GROUP BY c.id_categorie
    ORDER BY nombre_biens DESC";
$stmt_cat = $db->prepare($stats_categories);
$stmt_cat->execute();
$categories_data = $stmt_cat->fetchAll();

// ==================== STATISTIQUES PAR RÉGION ====================
$stats_regions = "SELECT 
    r.nom_region,
    COUNT(DISTINCT b.id_bien) as nombre_biens,
    AVG(b.prix) as prix_moyen
    FROM Region r
    LEFT JOIN Province p ON r.id_region = p.id_region
    LEFT JOIN Commune c ON p.id_province = c.id_province
    LEFT JOIN Quartier q ON c.id_commune = q.id_commune
    LEFT JOIN Bien b ON q.id_quartier = b.id_quartier
    WHERE b.id_bien IS NOT NULL
    GROUP BY r.id_region
    ORDER BY nombre_biens DESC
    LIMIT 10";
$stmt_reg = $db->prepare($stats_regions);
$stmt_reg->execute();
$regions_data = $stmt_reg->fetchAll();

// ==================== TOP AGENTS ====================
$top_agents = "SELECT 
    u.id_utilisateur, u.prenom, u.nom, u.email,
    COUNT(DISTINCT b.id_bien) as nb_biens,
    SUM(b.vue_count) as total_vues,
    COUNT(DISTINCT t.id_transaction) as nb_transactions,
    COALESCE(SUM(t.prix_final), 0) as volume_affaires
    FROM Utilisateur u
    LEFT JOIN Bien b ON u.id_utilisateur = b.id_utilisateur
    LEFT JOIN Transaction t ON b.id_bien = t.id_bien AND t.statut = 'finalisée'
    WHERE u.role = 'agent'
    GROUP BY u.id_utilisateur
    ORDER BY nb_biens DESC
    LIMIT 10";
$stmt_agents = $db->prepare($top_agents);
$stmt_agents->execute();
$agents_data = $stmt_agents->fetchAll();

// ==================== BIENS LES PLUS VUS ====================
$top_biens = "SELECT 
    b.id_bien, b.titre, b.prix, b.vue_count,
    t.nom_type, q.nom_quartier,
    CONCAT(u.prenom, ' ', u.nom) as proprietaire,
    COUNT(DISTINCT f.id_favori) as nb_favoris,
    COUNT(DISTINCT v.id_visite) as nb_visites
    FROM Bien b
    LEFT JOIN Type t ON b.id_type = t.id_type
    LEFT JOIN Quartier q ON b.id_quartier = q.id_quartier
    LEFT JOIN Utilisateur u ON b.id_utilisateur = u.id_utilisateur
    LEFT JOIN Favoris f ON b.id_bien = f.id_bien
    LEFT JOIN Visite v ON b.id_bien = v.id_bien
    WHERE b.statut = 'disponible'
    GROUP BY b.id_bien
    ORDER BY b.vue_count DESC
    LIMIT 10";
$stmt_biens = $db->prepare($top_biens);
$stmt_biens->execute();
$biens_data = $stmt_biens->fetchAll();

// ==================== ÉVOLUTION INSCRIPTIONS (30 derniers jours) ====================
$evolution_users = "SELECT 
    DATE(date_inscription) as date,
    COUNT(*) as nombre
    FROM Utilisateur
    WHERE date_inscription >= :date
    GROUP BY DATE(date_inscription)
    ORDER BY date ASC";
$stmt_evo = $db->prepare($evolution_users);
$stmt_evo->bindParam(':date', $date_debut);
$stmt_evo->execute();
$evolution_data = $stmt_evo->fetchAll();

// ==================== TAUX DE CONVERSION ====================
$conversion = "SELECT 
    (SELECT COUNT(DISTINCT id_bien) FROM Statistique_Consultation) as biens_vus,
    (SELECT COUNT(DISTINCT id_bien) FROM Message WHERE id_bien IS NOT NULL) as biens_contactes,
    (SELECT COUNT(DISTINCT id_bien) FROM Visite) as biens_visites,
    (SELECT COUNT(DISTINCT id_bien) FROM Transaction WHERE statut = 'finalisée') as biens_vendus";
$stmt_conv = $db->prepare($conversion);
$stmt_conv->execute();
$conversion_data = $stmt_conv->fetch();

// Calcul des taux
$taux_contact = $conversion_data['biens_vus'] > 0 ? 
    ($conversion_data['biens_contactes'] / $conversion_data['biens_vus']) * 100 : 0;
$taux_visite = $conversion_data['biens_contactes'] > 0 ? 
    ($conversion_data['biens_visites'] / $conversion_data['biens_contactes']) * 100 : 0;
$taux_vente = $conversion_data['biens_visites'] > 0 ? 
    ($conversion_data['biens_vendus'] / $conversion_data['biens_visites']) * 100 : 0;
?>

<div class="container" style="margin-top: 2rem; margin-bottom: 4rem;">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 2rem;">
        <h1>
            <i class="fas fa-chart-line"></i> Statistiques Avancées
        </h1>
        
        <!-- Sélecteur de période -->
        <form method="GET" action="">
            <select name="periode" class="form-control" onchange="this.form.submit()" style="width: 200px;">
                <option value="7" <?php echo $periode == '7' ? 'selected' : ''; ?>>7 derniers jours</option>
                <option value="30" <?php echo $periode == '30' ? 'selected' : ''; ?>>30 derniers jours</option>
                <option value="90" <?php echo $periode == '90' ? 'selected' : ''; ?>>3 derniers mois</option>
                <option value="365" <?php echo $periode == '365' ? 'selected' : ''; ?>>12 derniers mois</option>
            </select>
        </form>
    </div>
    
    <!-- ==================== KPIs PRINCIPAUX ==================== -->
    <div style="background: linear-gradient(135deg, var(--primary-color) 0%, var(--primary-dark) 100%); 
                color: white; padding: 2rem; border-radius: 12px; margin-bottom: 2rem;">
        <h2 style="margin-bottom: 1.5rem;">📊 Indicateurs Clés de Performance (KPIs)</h2>
        
        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.5rem;">
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Utilisateurs</p>
                <h2 style="font-size: 2.5rem; margin-bottom: 0.25rem;"><?php echo number_format($global['total_users']); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">
                    <i class="fas fa-arrow-up"></i> +<?php echo $global['nouveaux_users']; ?> sur <?php echo $periode; ?>j
                </p>
            </div>
            
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Biens</p>
                <h2 style="font-size: 2.5rem; margin-bottom: 0.25rem;"><?php echo number_format($global['total_biens']); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">
                    <i class="fas fa-arrow-up"></i> +<?php echo $global['nouveaux_biens']; ?> sur <?php echo $periode; ?>j
                </p>
            </div>
            
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Transactions</p>
                <h2 style="font-size: 2.5rem; margin-bottom: 0.25rem;"><?php echo number_format($global['total_transactions']); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">
                    <i class="fas fa-arrow-up"></i> +<?php echo $global['nouvelles_transactions']; ?> sur <?php echo $periode; ?>j
                </p>
            </div>
            
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Revenu Total</p>
                <h2 style="font-size: 2rem; margin-bottom: 0.25rem;"><?php echo formatPrice($global['revenue_total'] ?: 0); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">
                    <?php echo formatPrice($global['revenue_periode'] ?: 0); ?> sur <?php echo $periode; ?>j
                </p>
            </div>
            
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Vues Totales</p>
                <h2 style="font-size: 2.5rem; margin-bottom: 0.25rem;"><?php echo number_format($global['total_vues']); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">Toutes les annonces</p>
            </div>
            
            <div style="background: rgba(255,255,255,0.1); padding: 1.5rem; border-radius: 8px; backdrop-filter: blur(10px);">
                <p style="opacity: 0.9; margin-bottom: 0.5rem;">Engagement</p>
                <h2 style="font-size: 2.5rem; margin-bottom: 0.25rem;"><?php echo number_format($global['total_messages'] + $global['total_visites']); ?></h2>
                <p style="font-size: 0.9rem; opacity: 0.8;">Messages + Visites</p>
            </div>
        </div>
    </div>
    
    <!-- ==================== TAUX DE CONVERSION ==================== -->
    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
        <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
            <i class="fas fa-funnel-dollar"></i> Entonnoir de Conversion
        </h2>
        
        <div style="display: grid; grid-template-columns: repeat(4, 1fr); gap: 1rem;">
            <div style="text-align: center; padding: 1.5rem; background: var(--bg-light); border-radius: 8px;">
                <i class="fas fa-eye" style="font-size: 2rem; color: var(--info); margin-bottom: 0.5rem;"></i>
                <h3 style="font-size: 1.8rem; color: var(--info); margin-bottom: 0.25rem;">
                    <?php echo number_format($conversion_data['biens_vus']); ?>
                </h3>
                <p style="color: var(--text-light); font-size: 0.9rem;">Biens Vus</p>
                <p style="font-weight: bold; color: var(--info);">100%</p>
            </div>
            
            <div style="text-align: center; padding: 1.5rem; background: var(--bg-light); border-radius: 8px;">
                <i class="fas fa-envelope" style="font-size: 2rem; color: var(--primary-color); margin-bottom: 0.5rem;"></i>
                <h3 style="font-size: 1.8rem; color: var(--primary-color); margin-bottom: 0.25rem;">
                    <?php echo number_format($conversion_data['biens_contactes']); ?>
                </h3>
                <p style="color: var(--text-light); font-size: 0.9rem;">Contactés</p>
                <p style="font-weight: bold; color: var(--primary-color);">
                    <?php echo number_format($taux_contact, 1); ?>%
                </p>
            </div>
            
            <div style="text-align: center; padding: 1.5rem; background: var(--bg-light); border-radius: 8px;">
                <i class="fas fa-calendar" style="font-size: 2rem; color: var(--warning); margin-bottom: 0.5rem;"></i>
                <h3 style="font-size: 1.8rem; color: var(--warning); margin-bottom: 0.25rem;">
                    <?php echo number_format($conversion_data['biens_visites']); ?>
                </h3>
                <p style="color: var(--text-light); font-size: 0.9rem;">Visités</p>
                <p style="font-weight: bold; color: var(--warning);">
                    <?php echo number_format($taux_visite, 1); ?>%
                </p>
            </div>
            
            <div style="text-align: center; padding: 1.5rem; background: var(--bg-light); border-radius: 8px;">
                <i class="fas fa-handshake" style="font-size: 2rem; color: var(--success); margin-bottom: 0.5rem;"></i>
                <h3 style="font-size: 1.8rem; color: var(--success); margin-bottom: 0.25rem;">
                    <?php echo number_format($conversion_data['biens_vendus']); ?>
                </h3>
                <p style="color: var(--text-light); font-size: 0.9rem;">Vendus</p>
                <p style="font-weight: bold; color: var(--success);">
                    <?php echo number_format($taux_vente, 1); ?>%
                </p>
            </div>
        </div>
    </div>
    
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-bottom: 2rem;">
        <!-- ==================== PAR TYPE DE TRANSACTION ==================== -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-exchange-alt"></i> Par Type de Transaction
            </h2>
            
            <?php foreach($types_data as $type): ?>
                <div style="margin-bottom: 1.5rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border-color);">
                    <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                        <strong style="text-transform: capitalize;"><?php echo $type['type_transaction']; ?></strong>
                        <span><?php echo $type['nombre']; ?> biens</span>
                    </div>
                    <div style="display: flex; justify-content: space-between; font-size: 0.9rem; color: var(--text-light);">
                        <span>Prix moyen: <?php echo formatPrice($type['prix_moyen']); ?></span>
                        <span><i class="fas fa-eye"></i> <?php echo number_format($type['total_vues']); ?> vues</span>
                    </div>
                    <div style="background: var(--bg-light); height: 8px; border-radius: 4px; margin-top: 0.5rem; overflow: hidden;">
                        <div style="background: var(--primary-color); height: 100%; width: <?php echo ($type['nombre'] / $global['total_biens']) * 100; ?>%;"></div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- ==================== PAR CATÉGORIE ==================== -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-layer-group"></i> Par Catégorie
            </h2>
            
            <?php foreach($categories_data as $cat): ?>
                <?php if($cat['nombre_biens'] > 0): ?>
                    <div style="margin-bottom: 1.5rem; padding-bottom: 1.5rem; border-bottom: 1px solid var(--border-color);">
                        <div style="display: flex; justify-content: space-between; margin-bottom: 0.5rem;">
                            <strong><?php echo e($cat['nom_categorie']); ?></strong>
                            <span><?php echo $cat['nombre_biens']; ?> biens</span>
                        </div>
                        <div style="display: flex; justify-content: space-between; font-size: 0.9rem; color: var(--text-light);">
                            <span>Prix moyen: <?php echo formatPrice($cat['prix_moyen']); ?></span>
                            <span><i class="fas fa-eye"></i> <?php echo number_format($cat['total_vues']); ?> vues</span>
                        </div>
                        <div style="background: var(--bg-light); height: 8px; border-radius: 4px; margin-top: 0.5rem; overflow: hidden;">
                            <div style="background: var(--success); height: 100%; width: <?php echo ($cat['nombre_biens'] / $global['total_biens']) * 100; ?>%;"></div>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- ==================== TOP 10 RÉGIONS ==================== -->
    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow); margin-bottom: 2rem;">
        <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
            <i class="fas fa-map-marked-alt"></i> Top 10 Régions
        </h2>
        
        <div style="overflow-x: auto;">
            <table style="width: 100%; border-collapse: collapse;">
                <thead>
                    <tr style="background: var(--bg-light); border-bottom: 2px solid var(--border-color);">
                        <th style="padding: 1rem; text-align: left;">#</th>
                        <th style="padding: 1rem; text-align: left;">Région</th>
                        <th style="padding: 1rem; text-align: center;">Nombre de Biens</th>
                        <th style="padding: 1rem; text-align: right;">Prix Moyen</th>
                        <th style="padding: 1rem; text-align: right;">Part du Marché</th>
                    </tr>
                </thead>
                <tbody>
                    <?php $index = 1; ?>
                    <?php foreach($regions_data as $region): ?>
                        <tr style="border-bottom: 1px solid var(--border-color);">
                            <td style="padding: 1rem; font-weight: bold;"><?php echo $index++; ?></td>
                            <td style="padding: 1rem;"><?php echo e($region['nom_region']); ?></td>
                            <td style="padding: 1rem; text-align: center;"><?php echo number_format($region['nombre_biens']); ?></td>
                            <td style="padding: 1rem; text-align: right; color: var(--primary-color); font-weight: bold;">
                                <?php echo formatPrice($region['prix_moyen']); ?>
                            </td>
                            <td style="padding: 1rem; text-align: right;">
                                <?php echo number_format(($region['nombre_biens'] / $global['total_biens']) * 100, 1); ?>%
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
    
    <div style="display: grid; grid-template-columns: 1fr 1fr; gap: 2rem; margin-bottom: 2rem;">
        <!-- ==================== TOP AGENTS ==================== -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-trophy"></i> Top 10 Agents
            </h2>
            
            <?php $rank = 1; ?>
            <?php foreach($agents_data as $agent): ?>
                <div style="display: flex; gap: 1rem; align-items: center; padding: 1rem; 
                            background: <?php echo $rank <= 3 ? 'var(--bg-light)' : 'white'; ?>; 
                            border-radius: 8px; margin-bottom: 0.5rem; border: 1px solid var(--border-color);">
                    <div style="width: 40px; height: 40px; border-radius: 50%; 
                                background: <?php echo $rank == 1 ? '#FFD700' : ($rank == 2 ? '#C0C0C0' : ($rank == 3 ? '#CD7F32' : 'var(--primary-color)')); ?>; 
                                color: white; display: flex; align-items: center; justify-content: center; 
                                font-weight: bold; font-size: 1.2rem; flex-shrink: 0;">
                        <?php echo $rank++; ?>
                    </div>
                    <div style="flex: 1; min-width: 0;">
                        <strong style="display: block;"><?php echo e($agent['prenom'] . ' ' . $agent['nom']); ?></strong>
                        <div style="font-size: 0.85rem; color: var(--text-light); margin-top: 0.25rem;">
                            <span><i class="fas fa-home"></i> <?php echo $agent['nb_biens']; ?> biens</span> | 
                            <span><i class="fas fa-eye"></i> <?php echo number_format($agent['total_vues']); ?> vues</span> | 
                            <span><i class="fas fa-handshake"></i> <?php echo $agent['nb_transactions']; ?> trans.</span>
                        </div>
                    </div>
                    <div style="text-align: right; font-weight: bold; color: var(--success);">
                        <?php echo formatPrice($agent['volume_affaires']); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
        
        <!-- ==================== BIENS LES PLUS VUS ==================== -->
        <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
            <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
                <i class="fas fa-fire"></i> Top 10 Biens les Plus Vus
            </h2>
            
            <?php foreach($biens_data as $bien): ?>
                <div style="padding: 1rem; border-bottom: 1px solid var(--border-color);">
                    <div style="display: flex; justify-content: space-between; align-items: start; margin-bottom: 0.5rem;">
                        <div style="flex: 1;">
                            <strong style="display: block; margin-bottom: 0.25rem;">
                                <a href="../biens/detail.php?id=<?php echo $bien['id_bien']; ?>" target="_blank">
                                    <?php echo e($bien['titre']); ?>
                                </a>
                            </strong>
                            <div style="font-size: 0.85rem; color: var(--text-light);">
                                <?php echo e($bien['nom_type']); ?> - <?php echo e($bien['nom_quartier']); ?>
                            </div>
                        </div>
                        <div style="text-align: right;">
                            <div style="font-weight: bold; color: var(--primary-color);">
                                <?php echo formatPrice($bien['prix']); ?>
                            </div>
                        </div>
                    </div>
                    <div style="display: flex; gap: 1rem; font-size: 0.85rem; color: var(--text-light);">
                        <span><i class="fas fa-eye"></i> <?php echo number_format($bien['vue_count']); ?> vues</span>
                        <span><i class="fas fa-heart"></i> <?php echo $bien['nb_favoris']; ?> favoris</span>
                        <span><i class="fas fa-calendar"></i> <?php echo $bien['nb_visites']; ?> visites</span>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    
    <!-- ==================== ÉVOLUTION INSCRIPTIONS ==================== -->
    <div style="background: white; padding: 2rem; border-radius: 12px; box-shadow: var(--shadow);">
        <h2 style="margin-bottom: 1.5rem; color: var(--primary-color);">
            <i class="fas fa-chart-area"></i> Évolution des Inscriptions (<?php echo $periode; ?> derniers jours)
        </h2>
        
        <div style="height: 300px; display: flex; align-items: end; gap: 0.5rem; padding: 1rem 0;">
            <?php 
            $max_users = max(array_column($evolution_data, 'nombre'));
            foreach($evolution_data as $evo): 
                $hauteur = $max_users > 0 ? ($evo['nombre'] / $max_users) * 100 : 0;
            ?>
                <div style="flex: 1; display: flex; flex-direction: column; align-items: center; gap: 0.5rem;">
                    <span style="font-size: 0.75rem; font-weight: bold;"><?php echo $evo['nombre']; ?></span>
                    <div style="width: 100%; height: <?php echo $hauteur; ?>%; 
                                background: linear-gradient(to top, var(--primary-color), var(--info)); 
                                border-radius: 4px 4px 0 0; min-height: 5px;
                                transition: all 0.3s ease;"
                         title="<?php echo $evo['nombre']; ?> inscription(s)">
                    </div>
                    <span style="font-size: 0.7rem; color: var(--text-light); writing-mode: vertical-rl; transform: rotate(180deg);">
                        <?php echo date('d/m', strtotime($evo['date'])); ?>
                    </span>
                </div>
            <?php endforeach; ?>
        </div>
        
        <p style="text-align: center; color: var(--text-light); margin-top: 1rem;">
            Total: <strong><?php echo array_sum(array_column($evolution_data, 'nombre')); ?></strong> nouvelles inscriptions
        </p>
    </div>
</div>

<style>
/* Animation au survol des barres */
div[title]:hover {
    opacity: 0.8;
    transform: scaleY(1.05);
}
</style>

<?php require_once '../../includes/footer.php'; ?>