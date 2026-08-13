// Toggle sidebar (desktop collapse / mobile drawer)
document.addEventListener('DOMContentLoaded', function () {
    const toggleBtn = document.getElementById('toggleSidebar');
    const sidebar = document.getElementById('sidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function () {
            if (window.innerWidth <= 900) {
                sidebar.classList.toggle('mobile-open');
            } else {
                sidebar.classList.toggle('collapsed');
            }
        });
    }

    // Confirmation avant suppression
    document.querySelectorAll('[data-confirm]').forEach(function (el) {
        el.addEventListener('click', function (e) {
            const msg = el.getAttribute('data-confirm') || 'Êtes-vous sûr ?';
            if (!confirm(msg)) e.preventDefault();
        });
    });

    // Auto-dismiss des alertes après 5s
    document.querySelectorAll('.alert').forEach(function (el) {
        setTimeout(function () {
            el.style.transition = 'opacity .4s';
            el.style.opacity = '0';
            setTimeout(function () { el.remove(); }, 400);
        }, 5000);
    });

    // Compteur de notifications non lues (appel AJAX léger)
    const notifCount = document.getElementById('notifCount');
    if (notifCount) {
        fetch(window.APP_URL_JS + '/modules/notifications/count_ajax.php')
            .then(r => r.ok ? r.json() : null)
            .then(data => {
                if (data && data.count > 0) {
                    notifCount.textContent = data.count;
                    notifCount.style.display = 'inline-block';
                }
            })
            .catch(() => {});
    }
});

/** Calcule dynamiquement un solde restant (utilisé dans le module paiements) */
function calculerSolde(montantDuId, montantPayeId, resultId) {
    const du = parseFloat(document.getElementById(montantDuId).value) || 0;
    const paye = parseFloat(document.getElementById(montantPayeId).value) || 0;
    document.getElementById(resultId).textContent = (du - paye).toLocaleString('fr-FR') + ' FCFA';
}
