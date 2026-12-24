(function () {
    'use strict';

    // Récupérer le thème sauvegardé ou utiliser le mode clair par défaut
    const currentTheme = localStorage.getItem('theme') || 'light';
    document.documentElement.setAttribute('data-theme', currentTheme);

    // Mettre à jour l'icône du bouton
    function updateThemeIcon(theme) {
        const icon = document.querySelector('#themeToggle i');
        if (icon) {
            icon.className = theme === 'dark' ? 'fas fa-sun' : 'fas fa-moon';
        }
    }

    // Initialiser l'icône au chargement
    updateThemeIcon(currentTheme);

    // Gestionnaire du bouton toggle
    document.addEventListener('DOMContentLoaded', function () {
        const themeToggle = document.getElementById('themeToggle');

        if (themeToggle) {
            themeToggle.addEventListener('click', function () {
                const currentTheme = document.documentElement.getAttribute('data-theme');
                const newTheme = currentTheme === 'dark' ? 'light' : 'dark';

                // Appliquer le nouveau thème
                document.documentElement.setAttribute('data-theme', newTheme);
                localStorage.setItem('theme', newTheme);

                // Mettre à jour l'icône
                updateThemeIcon(newTheme);

                // Animation du bouton
                themeToggle.style.transform = 'scale(0.9)';
                setTimeout(() => {
                    themeToggle.style.transform = 'scale(1)';
                }, 150);
            });
        }
    });
})();

// Fermeture automatique des alertes
document.addEventListener('DOMContentLoaded', function () {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            alert.style.opacity = '0';
            setTimeout(() => alert.remove(), 300);
        }, 5000);
    });
});

// Confirmation de suppression
function confirmDelete(message = 'Êtes-vous sûr de vouloir supprimer ?') {
    return confirm(message);
}

// Prévisualisation d'image
function previewImage(input, previewId) {
    if (input.files && input.files[0]) {
        const reader = new FileReader();
        reader.onload = function (e) {
            document.getElementById(previewId).src = e.target.result;
            document.getElementById(previewId).style.display = 'block';
        };
        reader.readAsDataURL(input.files[0]);
    }
}

// Validation de formulaire
function validateForm(formId) {
    const form = document.getElementById(formId);
    const inputs = form.querySelectorAll('[required]');
    let isValid = true;

    inputs.forEach(input => {
        if (!input.value.trim()) {
            input.style.borderColor = 'var(--danger)';
            isValid = false;
        } else {
            input.style.borderColor = 'var(--border-color)';
        }
    });

    return isValid;
}

// Formater le prix en temps réel
function formatPriceInput(input) {
    let value = input.value.replace(/\D/g, '');
    input.value = value;
}

// Toggle mot de passe
function togglePassword(inputId) {
    const input = document.getElementById(inputId);
    const icon = event.target;

    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

// Ajouter aux favoris
async function toggleFavoris(bienId) {
    try {
        console.log("Envoi de la requête pour le bien ID:", bienId);

        const response = await fetch('../../api/favoris.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
            },
            body: JSON.stringify({ bien_id: bienId, action: 'toggle' }),
            credentials: 'include' // Important pour envoyer les cookies de session
        });

        console.log("Réponse reçue, status:", response.status);

        const data = await response.json();
        console.log("Données reçues:", data);

        if (data.success) {
            const icon = document.querySelector(`[data-bien-id="${bienId}"]`);
            if (icon) {
                icon.classList.toggle('fas');
                icon.classList.toggle('far');
            }
            showNotification(data.message, 'success');
        } else {
            showNotification(data.message || 'Erreur lors de l\'ajout aux favoris', 'danger');
        }
    } catch (error) {
        console.error("Erreur fetch:", error);
        showNotification('Erreur réseau: ' + error.message, 'danger');
    }
}

// Notification toast
function showNotification(message, type = 'info') {
    const notification = document.createElement('div');
    notification.className = `alert alert-${type}`;
    notification.style.position = 'fixed';
    notification.style.top = '20px';
    notification.style.right = '20px';
    notification.style.zIndex = '9999';
    notification.style.minWidth = '300px';
    notification.textContent = message;

    document.body.appendChild(notification);

    setTimeout(() => {
        notification.style.opacity = '0';
        setTimeout(() => notification.remove(), 300);
    }, 3000);
}

// Chargement dynamique des provinces
async function loadProvinces(regionId, selectId) {
    try {
        const response = await fetch(`../../api/geo.php?action=provinces&region_id=${regionId}`);
        const data = await response.json();

        const select = document.getElementById(selectId);
        select.innerHTML = '<option value="">Sélectionnez une province</option>';

        data.forEach(province => {
            const option = document.createElement('option');
            option.value = province.id_province;
            option.textContent = province.nom_province;
            select.appendChild(option);
        });
    } catch (error) {
        console.error('Erreur lors du chargement des provinces', error);
    }
}

// Chargement dynamique des communes
async function loadCommunes(provinceId, selectId) {
    try {
        const response = await fetch(`../../api/geo.php?action=communes&province_id=${provinceId}`);
        const data = await response.json();

        const select = document.getElementById(selectId);
        select.innerHTML = '<option value="">Sélectionnez une commune</option>';

        data.forEach(commune => {
            const option = document.createElement('option');
            option.value = commune.id_commune;
            option.textContent = commune.nom_commune;
            select.appendChild(option);
        });
    } catch (error) {
        console.error('Erreur lors du chargement des communes', error);
    }
}

// Chargement dynamique des quartiers
async function loadQuartiers(communeId, selectId) {
    try {
        const response = await fetch(`../../api/geo.php?action=quartiers&commune_id=${communeId}`);
        const data = await response.json();

        const select = document.getElementById(selectId);
        select.innerHTML = '<option value="">Sélectionnez un quartier</option>';

        data.forEach(quartier => {
            const option = document.createElement('option');
            option.value = quartier.id_quartier;
            option.textContent = quartier.nom_quartier;
            select.appendChild(option);
        });
    } catch (error) {
        console.error('Erreur lors du chargement des quartiers', error);
    }
}

// Menu mobile
function toggleMobileMenu() {
    const menu = document.querySelector('.nav-menu');
    menu.classList.toggle('active');
}
