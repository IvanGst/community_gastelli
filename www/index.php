<?php
declare(strict_types=1);

session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

require_once __DIR__ . '/Recensione.php';

set_exception_handler(static function (Throwable $exception): void {
    error_log((string) $exception);
    http_response_code(500);
    echo '<!doctype html><html lang="it"><meta charset="utf-8"><title>Errore</title>';
    echo '<p>Si è verificato un errore. Verifica che il database sia avviato e riprova.</p></html>';
});

$pdo = new PDO(
    'mysql:host=' . getenv('DB_HOST') . ';dbname=' . getenv('DB_NAME') . ';charset=utf8mb4',
    (string) getenv('DB_USER'),
    (string) getenv('DB_PASSWORD'),
    [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]
);

function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

function loggedIn(): bool
{
    return isset($_SESSION['user_id'], $_SESSION['username']);
}

function csrfField(): string
{
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return '<input type="hidden" name="csrf_token" value="' . e($_SESSION['csrf_token']) . '">';
}

function checkCsrf(): void
{
    $token = $_POST['csrf_token'] ?? null;
    if (!is_string($token)
        || !isset($_SESSION['csrf_token'])
        || !hash_equals($_SESSION['csrf_token'], $token)) {
        http_response_code(400);
        exit('Richiesta non valida. Ricarica la pagina e riprova.');
    }
}

function showMessage(string $message, string $type = 'success'): void
{
    $_SESSION['message'] = ['text' => $message, 'type' => $type];
}

function pageHeader(string $title): void
{
    $message = $_SESSION['message'] ?? null;
    unset($_SESSION['message']);
    ?>
    <!doctype html>
    <html lang="it">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <title><?= e($title) ?> | Community Recensione Stadi</title>
        <link rel="stylesheet" href="style/style.css">
    </head>
    <body>
    <header class="site-header">
        <a class="brand" href="index.php"><span class="brand-mark">C</span> Recensione Stadi</a>
        <nav aria-label="Navigazione principale">
            <a href="index.php">Recensioni</a>
            <?php if (loggedIn()): ?>
                <a href="index.php?pagina=inserisci">Scrivi recensione</a>
                <a href="index.php?pagina=gestisci">Le mie recensioni</a>
                <span class="nav-user"><?= e((string) $_SESSION['username']) ?></span>
                <form class="nav-form" method="post" action="index.php">
                    <?= csrfField() ?>
                    <input type="hidden" name="pagina" value="esci">
                    <button class="nav-link" type="submit">Esci</button>
                </form>
            <?php else: ?>
                <a href="index.php?pagina=login">Accedi</a>
                <a class="nav-register" href="index.php?pagina=registrati">Registrati</a>
            <?php endif; ?>
        </nav>
    </header>
    <main class="container">
        <?php if (is_array($message)): ?>
            <p class="notice <?= e((string) $message['type']) ?>" role="status"><?= e((string) $message['text']) ?></p>
        <?php endif; ?>
    <?php
}

function pageFooter(): void
{
    ?>
    </main>
    <footer class="site-footer">Le esperienze dei tifosi, stadio per stadio.</footer>
    </body>
    </html>
    <?php
}

function reviewInput(array $input): array
{
    $values = [];
    foreach ([
        'nome_stadio', 'citta', 'paese', 'evento', 'data_evento',
        'voto_stadio', 'motivazione_stadio', 'voto_servizi', 'motivazione_servizi',
    ] as $field) {
        $values[$field] = trim(is_string($input[$field] ?? null) ? $input[$field] : '');
    }

    $errors = [];
    foreach (['nome_stadio' => 100, 'citta' => 100, 'paese' => 100] as $field => $maxLength) {
        if ($values[$field] === '' || strlen($values[$field]) > $maxLength) {
            $errors[] = 'Inserisci nome, città e paese dello stadio (massimo 100 caratteri ciascuno).';
            break;
        }
    }
    if ($values['evento'] === '' || strlen($values['evento']) > 150) {
        $errors[] = "L'evento è obbligatorio e non può superare 150 caratteri.";
    }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $values['data_evento']);
    if ($date === false || $date->format('Y-m-d') !== $values['data_evento']) {
        $errors[] = "Inserisci una data dell'evento valida.";
    }
    foreach (['voto_stadio', 'voto_servizi'] as $field) {
        $vote = filter_var($values[$field], FILTER_VALIDATE_INT);
        if ($vote === false || $vote < 1 || $vote > 10) {
            $errors[] = 'I voti devono essere numeri da 1 a 10.';
            break;
        }
        $values[$field] = $vote;
    }
    foreach (['motivazione_stadio', 'motivazione_servizi'] as $field) {
        if ($values[$field] === '' || strlen($values[$field]) > 1000) {
            $errors[] = 'Le motivazioni sono obbligatorie e non possono superare 1000 caratteri.';
            break;
        }
    }

    return [$values, $errors];
}

function findOrAddStadium(PDO $pdo, string $name, string $city, string $country): int
{
    $statement = $pdo->prepare(
        'SELECT id FROM stadi WHERE nome = :nome AND citta = :citta AND paese = :paese LIMIT 1'
    );
    $statement->execute(['nome' => $name, 'citta' => $city, 'paese' => $country]);
    $id = $statement->fetchColumn();
    if ($id !== false) {
        return (int) $id;
    }

    $statement = $pdo->prepare(
        'INSERT INTO stadi (nome, citta, paese) VALUES (:nome, :citta, :paese)'
    );
    $statement->execute(['nome' => $name, 'citta' => $city, 'paese' => $country]);

    return (int) $pdo->lastInsertId();
}

function uploadedPhoto(?string $currentPhoto = null, bool $removePhoto = false): array
{
    if ($removePhoto) {
        return [null, null, $currentPhoto];
    }

    $file = $_FILES['foto'] ?? null;
    if (!is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return [$currentPhoto, null, null];
    }
    $temp = $file['tmp_name'] ?? null;
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_string($temp) || !is_uploaded_file($temp)) {
        return [$currentPhoto, 'Caricamento della foto non riuscito.', null];
    }
    if (!is_int($file['size'] ?? null) || $file['size'] > 2 * 1024 * 1024) {
        return [$currentPhoto, 'La foto non può superare 2 MB.', null];
    }

    $types = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($temp);
    if (!is_string($mime) || !isset($types[$mime])) {
        return [$currentPhoto, 'Usa una foto in formato JPG, PNG o WebP.', null];
    }

    $folder = __DIR__ . '/uploads';
    if (!is_dir($folder) && !mkdir($folder, 0755, true) && !is_dir($folder)) {
        throw new RuntimeException('Impossibile creare la cartella delle foto.');
    }
    $name = bin2hex(random_bytes(16)) . '.' . $types[$mime];
    if (!move_uploaded_file($temp, $folder . '/' . $name)) {
        throw new RuntimeException('Impossibile salvare la foto.');
    }

    return ['uploads/' . $name, null, $currentPhoto];
}

function removePhoto(?string $photo): void
{
    if ($photo !== null && preg_match('~\Auploads/[a-f0-9]{32}\.(?:jpg|png|webp)\z~', $photo) === 1) {
        $path = __DIR__ . '/' . $photo;
        if (is_file($path) && !unlink($path)) {
            throw new RuntimeException('Impossibile eliminare la foto.');
        }
    }
}

function renderReview(Recensione $review): void
{
    ?>
    <article class="review-card">
        <header class="review-header">
            <div>
                <p class="eyebrow"><?= e($review->citta ?? '') ?> · <?= e($review->paese ?? '') ?></p>
                <h3><?= e($review->stadioNome ?? 'Stadio') ?></h3>
                <p class="event-meta"><?= e($review->evento) ?> · <?= e(date('d/m/Y', strtotime($review->dataEvento))) ?></p>
            </div>
            <p class="review-author">di <strong><?= e($review->username ?? 'utente') ?></strong></p>
        </header>
        <?php if ($review->foto !== null): ?>
            <img class="review-photo" src="<?= e($review->foto) ?>" alt="Foto condivisa della visita allo stadio" loading="lazy">
        <?php endif; ?>
        <div class="ratings">
            <section>
                <h4>Stadio <span class="score"><?= $review->votoStadio ?>/10</span></h4>
                <p><?= nl2br(e($review->motivazioneStadio)) ?></p>
            </section>
            <section>
                <h4>Servizi <span class="score"><?= $review->votoServizi ?>/10</span></h4>
                <p><?= nl2br(e($review->motivazioneServizi)) ?></p>
            </section>
        </div>
        <?php if (loggedIn() && $review->idUtente === (int) $_SESSION['user_id']): ?>
            <div class="review-actions">
                <a class="button secondary" href="index.php?pagina=modifica&id=<?= (int) $review->id ?>">Modifica</a>
                <form method="post" action="index.php" onsubmit="return confirm('Vuoi eliminare questa recensione?');">
                    <?= csrfField() ?>
                    <input type="hidden" name="pagina" value="elimina">
                    <input type="hidden" name="id" value="<?= (int) $review->id ?>">
                    <button class="button danger" type="submit">Elimina</button>
                </form>
            </div>
        <?php endif; ?>
    </article>
    <?php
}

$page = $_POST['pagina'] ?? $_GET['pagina'] ?? 'home';
$allowedPages = ['home', 'login', 'registrati', 'inserisci', 'gestisci', 'modifica', 'elimina', 'esci'];
if (!is_string($page) || !in_array($page, $allowedPages, true)) {
    http_response_code(404);
    exit('Pagina non trovata.');
}

$privatePages = ['inserisci', 'gestisci', 'modifica', 'elimina'];
if (in_array($page, $privatePages, true) && !loggedIn()) {
    showMessage('Accedi per continuare.', 'error');
    redirect('index.php?pagina=login');
}
if (in_array($page, ['login', 'registrati'], true) && loggedIn()) {
    redirect('index.php');
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    checkCsrf();
}

$errors = [];
$username = '';
$reviewValues = [
    'nome_stadio' => '',
    'citta' => '',
    'paese' => '',
    'evento' => '',
    'data_evento' => '',
    'voto_stadio' => '',
    'motivazione_stadio' => '',
    'voto_servizi' => '',
    'motivazione_servizi' => '',
];
$reviewToEdit = null;

if ($page === 'modifica') {
    $idInput = $_GET['id'] ?? $_POST['id'] ?? null;
    $reviewId = is_string($idInput) ? filter_var($idInput, FILTER_VALIDATE_INT) : false;
    if ($reviewId === false || $reviewId < 1) {
        http_response_code(400);
        exit('Recensione non valida.');
    }
    $reviewToEdit = Recensione::trova($pdo, $reviewId);
    if ($reviewToEdit === null || $reviewToEdit->idUtente !== (int) $_SESSION['user_id']) {
        http_response_code(404);
        exit('Recensione non trovata.');
    }
    $reviewValues = [
        'nome_stadio' => (string) $reviewToEdit->stadioNome,
        'citta' => (string) $reviewToEdit->citta,
        'paese' => (string) $reviewToEdit->paese,
        'evento' => $reviewToEdit->evento,
        'data_evento' => $reviewToEdit->dataEvento,
        'voto_stadio' => (string) $reviewToEdit->votoStadio,
        'motivazione_stadio' => $reviewToEdit->motivazioneStadio,
        'voto_servizi' => (string) $reviewToEdit->votoServizi,
        'motivazione_servizi' => $reviewToEdit->motivazioneServizi,
    ];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($page === 'login') {
        $usernameInput = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $username = is_string($usernameInput) ? trim($usernameInput) : '';
        $statement = $pdo->prepare(
            'SELECT id, username, password_hash FROM utenti WHERE username = :username LIMIT 1'
        );
        $statement->execute(['username' => $username]);
        $user = $statement->fetch();
        if (is_string($password) && $user !== false && password_verify($password, (string) $user['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $user['id'];
            $_SESSION['username'] = (string) $user['username'];
            showMessage('Accesso effettuato.');
            redirect('index.php');
        }
        $errors[] = 'Nome utente o password non validi.';
    } elseif ($page === 'registrati') {
        $usernameInput = $_POST['username'] ?? '';
        $password = $_POST['password'] ?? '';
        $username = is_string($usernameInput) ? trim($usernameInput) : '';
        if (!preg_match('/\A[a-zA-Z0-9_.-]{3,50}\z/', $username)) {
            $errors[] = 'Il nome utente deve avere 3-50 caratteri: lettere, numeri, punto, trattino o underscore.';
        }
        if (!is_string($password) || strlen($password) < 8 || strlen($password) > 72) {
            $errors[] = 'La password deve contenere almeno 8 caratteri e non superare 72 byte.';
        }
        if ($errors === []) {
            $statement = $pdo->prepare('SELECT id FROM utenti WHERE username = :username LIMIT 1');
            $statement->execute(['username' => $username]);
            if ($statement->fetch() !== false) {
                $errors[] = 'Questo nome utente è già registrato.';
            } else {
                $statement = $pdo->prepare(
                    'INSERT INTO utenti (username, password_hash) VALUES (:username, :password_hash)'
                );
                $statement->execute([
                    'username' => $username,
                    'password_hash' => password_hash($password, PASSWORD_DEFAULT),
                ]);
                session_regenerate_id(true);
                $_SESSION['user_id'] = (int) $pdo->lastInsertId();
                $_SESSION['username'] = $username;
                showMessage('Registrazione completata. Benvenuto nella community!');
                redirect('index.php');
            }
        }
    } elseif ($page === 'esci') {
        $_SESSION = [];
        session_destroy();
        redirect('index.php');
    } elseif ($page === 'elimina') {
        $idInput = $_POST['id'] ?? null;
        $reviewId = is_string($idInput) ? filter_var($idInput, FILTER_VALIDATE_INT) : false;
        if ($reviewId === false || $reviewId < 1) {
            http_response_code(400);
            exit('Recensione non valida.');
        }
        $review = Recensione::trova($pdo, $reviewId);
        if ($review === null || $review->idUtente !== (int) $_SESSION['user_id']
            || !Recensione::elimina($pdo, $reviewId, (int) $_SESSION['user_id'])) {
            http_response_code(404);
            exit('Recensione non trovata.');
        }
        removePhoto($review->foto);
        showMessage('Recensione eliminata.');
        redirect('index.php?pagina=gestisci');
    } elseif ($page === 'inserisci' || $page === 'modifica') {
        [$reviewValues, $errors] = reviewInput($_POST);
        if ($errors === []) {
            $stadiumId = findOrAddStadium(
                $pdo,
                $reviewValues['nome_stadio'],
                $reviewValues['citta'],
                $reviewValues['paese']
            );
            if ($page === 'inserisci') {
                [$photo, $photoError] = uploadedPhoto();
            } else {
                [$photo, $photoError, $oldPhoto] = uploadedPhoto(
                    $reviewToEdit->foto,
                    ($_POST['rimuovi_foto'] ?? '') === '1'
                );
            }
            if ($photoError !== null) {
                $errors[] = $photoError;
            } elseif ($page === 'inserisci') {
                (new Recensione(
                    null,
                    (int) $_SESSION['user_id'],
                    $stadiumId,
                    $reviewValues['evento'],
                    $reviewValues['data_evento'],
                    $photo,
                    (int) $reviewValues['voto_stadio'],
                    $reviewValues['motivazione_stadio'],
                    (int) $reviewValues['voto_servizi'],
                    $reviewValues['motivazione_servizi']
                ))->salva($pdo);
                showMessage('Recensione pubblicata.');
                redirect('index.php');
            } else {
                $reviewToEdit->idStadio = $stadiumId;
                $reviewToEdit->evento = $reviewValues['evento'];
                $reviewToEdit->dataEvento = $reviewValues['data_evento'];
                $reviewToEdit->foto = $photo;
                $reviewToEdit->votoStadio = (int) $reviewValues['voto_stadio'];
                $reviewToEdit->motivazioneStadio = $reviewValues['motivazione_stadio'];
                $reviewToEdit->votoServizi = (int) $reviewValues['voto_servizi'];
                $reviewToEdit->motivazioneServizi = $reviewValues['motivazione_servizi'];
                $reviewToEdit->salva($pdo);
                removePhoto($oldPhoto);
                showMessage('Recensione aggiornata.');
                redirect('index.php?pagina=gestisci');
            }
        }
    }
}

if ($page === 'esci' && $_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit('Metodo non consentito.');
}

if (in_array($page, ['login', 'registrati'], true)) {
    pageHeader($page === 'login' ? 'Accedi' : 'Registrati');
    ?>
    <section class="form-card">
        <p class="eyebrow"><?= $page === 'login' ? 'Bentornato allo stadio' : 'Unisciti ai tifosi' ?></p>
        <h1><?= $page === 'login' ? 'Accedi' : 'Crea il tuo account' ?></h1>
        <?php foreach ($errors as $error): ?><p class="form-error"><?= e($error) ?></p><?php endforeach; ?>
        <form method="post" action="index.php">
            <?= csrfField() ?>
            <input type="hidden" name="pagina" value="<?= e($page) ?>">
            <label for="username">Nome utente</label>
            <input id="username" name="username" type="text" minlength="3" maxlength="50" autocomplete="username" required value="<?= e($username) ?>">
            <label for="password">Password</label>
            <input id="password" name="password" type="password" <?= $page === 'registrati' ? 'minlength="8" maxlength="72" autocomplete="new-password"' : 'autocomplete="current-password"' ?> required>
            <button class="button" type="submit"><?= $page === 'login' ? 'Accedi' : 'Registrati' ?></button>
        </form>
        <?php if ($page === 'login'): ?>
            <p>Non hai un account? <a href="index.php?pagina=registrati">Registrati</a>.</p>
        <?php else: ?>
            <p>Hai già un account? <a href="index.php?pagina=login">Accedi</a>.</p>
        <?php endif; ?>
    </section>
    <?php
    pageFooter();
    exit;
}

if ($page === 'inserisci' || $page === 'modifica') {
    pageHeader($page === 'inserisci' ? 'Scrivi una recensione' : 'Modifica recensione');
    ?>
    <section class="form-card wide">
        <p class="eyebrow">Condividi la tua esperienza</p>
        <h1><?= $page === 'inserisci' ? 'Scrivi una recensione' : 'Modifica recensione' ?></h1>
        <?php foreach ($errors as $error): ?><p class="form-error"><?= e($error) ?></p><?php endforeach; ?>
        <form method="post" action="index.php" enctype="multipart/form-data">
            <?= csrfField() ?>
            <input type="hidden" name="pagina" value="<?= e($page) ?>">
            <?php if ($page === 'modifica'): ?>
                <input type="hidden" name="id" value="<?= (int) $reviewToEdit->id ?>">
            <?php endif; ?>
            <label for="nome_stadio">Nome dello stadio</label>
            <input id="nome_stadio" name="nome_stadio" maxlength="100" required value="<?= e($reviewValues['nome_stadio']) ?>" placeholder="Es. San Siro">
            <div class="form-grid">
                <section>
                    <label for="citta">Città</label>
                    <input id="citta" name="citta" maxlength="100" required value="<?= e($reviewValues['citta']) ?>">
                </section>
                <section>
                    <label for="paese">Paese</label>
                    <input id="paese" name="paese" maxlength="100" required value="<?= e($reviewValues['paese']) ?>">
                </section>
            </div>
            <p class="form-hint">Se lo stadio non è ancora nel sito, verrà aggiunto automaticamente.</p>
            <label for="evento">Evento</label>
            <input id="evento" name="evento" maxlength="150" required value="<?= e($reviewValues['evento']) ?>" placeholder="Es. Inter - Milan">
            <label for="data_evento">Data dell'evento</label>
            <input id="data_evento" name="data_evento" type="date" required value="<?= e($reviewValues['data_evento']) ?>">
            <?php if ($page === 'modifica' && $reviewToEdit->foto !== null): ?>
                <p>Foto attuale: <a href="<?= e($reviewToEdit->foto) ?>" target="_blank" rel="noopener">visualizza</a></p>
                <label class="checkbox-label"><input type="checkbox" name="rimuovi_foto" value="1"> Rimuovi la foto attuale</label>
            <?php endif; ?>
            <label for="foto">Foto (facoltativa, JPG/PNG/WebP, massimo 2 MB)</label>
            <input id="foto" name="foto" type="file" accept="image/jpeg,image/png,image/webp">
            <div class="form-grid">
                <section>
                    <label for="voto_stadio">Voto allo stadio (1-10)</label>
                    <input id="voto_stadio" name="voto_stadio" type="number" min="1" max="10" required value="<?= e((string) $reviewValues['voto_stadio']) ?>">
                    <label for="motivazione_stadio">Motivazione</label>
                    <textarea id="motivazione_stadio" name="motivazione_stadio" maxlength="1000" rows="5" required><?= e($reviewValues['motivazione_stadio']) ?></textarea>
                </section>
                <section>
                    <label for="voto_servizi">Voto ai servizi (1-10)</label>
                    <input id="voto_servizi" name="voto_servizi" type="number" min="1" max="10" required value="<?= e((string) $reviewValues['voto_servizi']) ?>">
                    <label for="motivazione_servizi">Motivazione</label>
                    <textarea id="motivazione_servizi" name="motivazione_servizi" maxlength="1000" rows="5" required><?= e($reviewValues['motivazione_servizi']) ?></textarea>
                </section>
            </div>
            <div class="form-actions">
                <button class="button" type="submit"><?= $page === 'inserisci' ? 'Pubblica recensione' : 'Salva modifiche' ?></button>
                <a class="button secondary" href="index.php?pagina=gestisci">Annulla</a>
            </div>
        </form>
    </section>
    <?php
    pageFooter();
    exit;
}

if ($page === 'gestisci') {
    $reviews = Recensione::tutte($pdo, (int) $_SESSION['user_id']);
    pageHeader('Le mie recensioni');
    ?>
    <section class="section-heading">
        <div><p class="eyebrow">Area personale</p><h1>Le mie recensioni</h1></div>
        <a class="button" href="index.php?pagina=inserisci">Nuova recensione</a>
    </section>
    <?php if ($reviews === []): ?>
        <section class="empty-state"><p>Non hai ancora pubblicato recensioni.</p><a href="index.php?pagina=inserisci">Scrivi la prima</a></section>
    <?php else: ?>
        <section class="review-list">
            <?php foreach ($reviews as $review): renderReview($review); endforeach; ?>
        </section>
    <?php endif; ?>
    <?php
    pageFooter();
    exit;
}

$reviews = Recensione::tutte($pdo);
pageHeader('Recensioni degli stadi');
?>
<section class="hero">
    <p class="eyebrow">Community Recensione Stadi</p>
    <h1>La partita si vive anche sugli spalti.</h1>
    <p>Scopri le esperienze della community: stadi, eventi, atmosfera e servizi.</p>
    <a class="button" href="index.php?pagina=<?= loggedIn() ? 'inserisci' : 'registrati' ?>">
        <?= loggedIn() ? 'Scrivi una recensione' : 'Unisciti alla community' ?>
    </a>
</section>
<section class="section-heading">
    <div><p class="eyebrow">Esperienze reali</p><h2>Ultime recensioni</h2></div>
    <span><?= count($reviews) ?> <?= count($reviews) === 1 ? 'recensione' : 'recensioni' ?></span>
</section>
<?php if ($reviews === []): ?>
    <section class="empty-state">
        <h3>Ancora nessuna recensione</h3>
        <p>Le recensioni pubblicate appariranno qui. Registrati per condividere la tua prima esperienza.</p>
    </section>
<?php else: ?>
    <section class="review-list" aria-label="Recensioni degli stadi">
        <?php foreach ($reviews as $review): renderReview($review); endforeach; ?>
    </section>
<?php endif; ?>
<?php pageFooter(); ?>
