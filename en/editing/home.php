<?php
require_once '../../config/session_init.php';
require_once '../../config/database.php';
require_once '../../includes/functions.php';
require_once '../../includes/theme.php';
checkBan($mysqli);

if (!isLoggedIn()) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'];
    $_SESSION['login_message'] = "Per accedere alla sezione editing devi essere loggato";

    header('Location: ../accedi');
    exit();
}

if (!isOwner()) {
    http_response_code(403);
    exit('Non autorizzato, scemo');
}
?>
<!DOCTYPE html>
<html lang="it"<?= cripsum_theme_html_attr() ?>>

<head>
    <?php include '../../includes/head-import.php'; ?>
    <link rel="stylesheet" href="<?= cripsum_theme_asset('/css/editing.css') ?>">
    <?php cripsum_theme_head(); ?>
    <title>Cripsum™ - Editing Home</title>
</head>

<body>
    <?php include '../../includes/navbar.php'; ?>
    

    <div class="editing-section">
        <div class="container-fluid py-5">
            <div class="row justify-content-center">
                <div class="col-lg-10">
                    <div class="editing-content">
                        <h1 class="editing-title">Benvenuto su Cripsum™</h1>
                        <p class="editing-subtitle">Risorse per i tuoi progetti di editing</p>
                        <div class="free-banner">
                            <p class="free-text"><i class="fa-solid fa-gift"></i> E la cosa migliore? È tutto completamente gratuito! :P</p>
                        </div>
                    </div>

                    <div class="resources-grid">
                        <div class="resource-card">
                            <div class="resource-icon">
                                <i class="fa-solid fa-book-open"></i>
                            </div>
                            <h3 class="resource-title">Tutorial & Preset</h3>
                            <p class="resource-description">Guide semplici con preset pronti da usare. Impara qualche tecnica interessante e prova subito gli effetti nei tuoi video.</p>
                            <a href="tutorials" class="resource-link">
                                <span>Inizia ad imparare</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="resource-card">
                            <div class="resource-icon success">
                                <i class="fa-solid fa-download"></i>
                            </div>
                            <h3 class="resource-title">Download</h3>
                            <p class="resource-description">Software, plugin e strumenti utili che uso anch'io per editare. Li aggiorno quando posso!</p>
                            <a href="downloads" class="resource-link success">
                                <span>Scarica ora</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="resource-card">
                            <div class="resource-icon warning">
                                <i class="fa-solid fa-film"></i>
                            </div>
                            <h3 class="resource-title">Clip & Flowframe</h3>
                            <p class="resource-description">Flowframe anime, clip da film e serie TV, animazioni manga e tanto altro per creare i tuoi edit.</p>
                            <a href="clips" class="resource-link warning">
                                <span>Scopri le risorse</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="resource-card">
                            <div class="resource-icon info">
                                <i class="fa-solid fa-layer-group"></i>
                            </div>
                            <h3 class="resource-title">Overlay</h3>
                            <p class="resource-description">Effetti visivi e overlay carini per dare quel tocco in più ai tuoi video.</p>
                            <a href="overlays" class="resource-link info">
                                <span>Visualizza overlay</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="resource-card">
                            <div class="resource-icon danger">
                                <i class="fa-solid fa-music"></i>
                            </div>
                            <h3 class="resource-title">Audio</h3>
                            <p class="resource-description">Una collezione di effetti sonori e musiche che ho raccolto per i miei edit.</p>
                            <a href="audio" class="resource-link danger">
                                <span>Ascolta ora</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>

                        <div class="resource-card">
                            <div class="resource-icon secondary">
                                <i class="fa-solid fa-file-archive"></i>
                            </div>
                            <h3 class="resource-title">Progetti</h3>
                            <p class="resource-description">File di progetto completi e template già pronti che puoi modificare e usare come vuoi.</p>
                            <a href="projects" class="resource-link secondary">
                                <span>Ottieni progetti</span>
                                <i class="fa-solid fa-arrow-right"></i>
                            </a>
                        </div>
                    </div>

                    <div class="cta-section">
                        <div class="cta-content">
                            <h2 class="cta-title">Un progetto fatto con passione</h2>
                            <p class="cta-description">Questo è un piccolo progetto personale creato con l'idea di condividere risorse utili per l'editing. Non sono un esperto, ma spero che possa essere d'aiuto a chi come me ama sperimentare e imparare cose nuove nel mondo creativo.</p>
                            <button class="cta-button">Esplora</button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include '../../includes/footer.php'; ?>
    <script
        src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/js/bootstrap.bundle.min.js"
        integrity="sha384-C6RzsynM9kWDrMNeT87bh95OGNyZPhcTNXj1NW7RuBCsyN/o0jlpcV8Qyq46cDfL"
        crossorigin="anonymous"></script>
    
</body>

</html>