<?php
/**
 * Redimensionne les images WordPress de plus de 1920 px de hauteur.
 * Déposer temporairement à la racine de WordPress, puis SUPPRIMER après usage.
 * Requiert l'extension PHP Imagick pour le traitement réel.
 * Ne modifie ni la base de données ni les métadonnées WordPress.
 */
declare(strict_types=1);

const ACCESS_KEY = 'REMPLACER_PAR_UN_LONG_MOT_DE_PASSE_ALEATOIRE';
const MAX_HEIGHT = 1920;
const JPEG_WEBP_QUALITY = 85;
const BATCH_SIZE = 5;

header('Cache-Control: no-store, private, max-age=0');
header('X-Robots-Tag: noindex, nofollow, noarchive');
header('X-Content-Type-Options: nosniff');

$uploads = __DIR__ . '/wp-content/uploads';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json; charset=UTF-8');
    $response = static function (array $data, int $code = 200): never {
        http_response_code($code);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    };

    if (ACCESS_KEY === 'REMPLACER_PAR_UN_LONG_MOT_DE_PASSE_ALEATOIRE') {
        $response(['error' => 'Configurez ACCESS_KEY dans le fichier PHP.'], 403);
    }
    $submittedKey = (string) ($_POST['password'] ?? '');
    if (!hash_equals(ACCESS_KEY, $submittedKey)) {
        $response(['error' => 'Mot de passe incorrect.'], 403);
    }
    if (!is_dir($uploads)) {
        $response(['error' => 'Dossier wp-content/uploads introuvable.'], 500);
    }
    $mode = (string) ($_POST['mode'] ?? '');
    if (!in_array($mode, ['preview', 'apply'], true)) {
        $response(['error' => 'Mode invalide.'], 400);
    }
    if ($mode === 'apply' && !class_exists('Imagick')) {
        $response(['error' => 'Extension PHP Imagick absente dans la version PHP utilisée par le site.'], 500);
    }

    @set_time_limit(90);
    $cursor = (string) ($_POST['cursor'] ?? '');
    $files = [];
    try {
        $directory = new RecursiveDirectoryIterator($uploads, FilesystemIterator::SKIP_DOTS);
        $iterator = new RecursiveIteratorIterator($directory);
        foreach ($iterator as $item) {
            if (!$item->isFile() || $item->isLink()) {
                continue;
            }
            $path = $item->getPathname();
            if (preg_match('~\.(?:jpe?g|png|webp)$~i', $path)) {
                $files[] = $path;
            }
        }
        sort($files, SORT_STRING);
    } catch (Throwable $e) {
        $response(['error' => 'Lecture des fichiers impossible : ' . $e->getMessage()], 500);
    }

    $checked = 0;
    $eligible = 0;
    $changed = 0;
    $saved = 0;
    $errors = [];
    $last = $cursor;
    $done = true;

    foreach ($files as $file) {
        if ($cursor !== '' && strcmp($file, $cursor) <= 0) {
            continue;
        }
        $last = $file;
        $checked++;
        $dimensions = @getimagesize($file);
        if ($dimensions === false || (int) $dimensions[1] <= MAX_HEIGHT) {
            continue;
        }
        $eligible++;

        if ($mode === 'apply') {
            $tmp = false;
            try {
                $im = new Imagick();
                $im->readImage($file);
                if ($im->getNumberImages() > 1) {
                    throw new RuntimeException('Image animée/multipage non traitée');
                }
                if (method_exists($im, 'autoOrientImage')) {
                    $im->autoOrientImage();
                }
                $height = $im->getImageHeight();
                $width = $im->getImageWidth();
                if ($height > MAX_HEIGHT) {
                    $newWidth = max(1, (int) round($width * MAX_HEIGHT / $height));
                    $im->resizeImage($newWidth, MAX_HEIGHT, Imagick::FILTER_LANCZOS, 1);
                }
                $format = strtolower($im->getImageFormat());
                if (in_array($format, ['jpeg', 'jpg', 'webp'], true)) {
                    $im->setImageCompressionQuality(JPEG_WEBP_QUALITY);
                } elseif ($format === 'png') {
                    $im->setOption('png:compression-level', '9');
                }
                $before = filesize($file);
                // Fichier temporaire dans le même dossier pour un remplacement atomique.
                $tmp = tempnam(dirname($file), '.resize_');
                if ($tmp === false) {
                    throw new RuntimeException('Impossible de créer le fichier temporaire');
                }
                $im->writeImage($tmp);
                $im->clear();
                if (filesize($tmp) === 0) {
                    throw new RuntimeException('Image temporaire vide');
                }
                chmod($tmp, fileperms($file) & 0777);
                $after = filesize($tmp);
                if (!rename($tmp, $file)) {
                    throw new RuntimeException('Impossible de remplacer le fichier original');
                }
                $tmp = false;
                $changed++;
                $saved += $before - $after;
            } catch (Throwable $e) {
                $errors[] = substr($file, strlen($uploads) + 1) . ' : ' . $e->getMessage();
            } finally {
                if (isset($im) && $im instanceof Imagick) {
                    $im->clear();
                }
                if (is_string($tmp) && is_file($tmp)) {
                    @unlink($tmp);
                }
            }
        }

        if ($eligible >= BATCH_SIZE) {
            $done = false; // Un appel supplémentaire confirmera la fin de la liste.
            break;
        }
    }

    $response([
        'done' => $done,
        'cursor' => $last,
        'checked' => $checked,
        'eligible' => $eligible,
        'changed' => $changed,
        'saved' => $saved,
        'errors' => $errors,
    ]);
}
?><!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Optimisation des images WordPress</title>
<style>
body{font:16px/1.5 system-ui,sans-serif;background:#f6f7fb;color:#222;max-width:750px;margin:6vh auto;padding:18px}
main{background:white;border:1px solid #ddd;border-radius:12px;padding:25px}
input,button{font:inherit;padding:10px;border-radius:7px}input{border:1px solid #bbb;width:min(95%,400px)}
button{background:#1865bd;color:white;border:0;margin:10px 8px 10px 0;cursor:pointer}
button:disabled{opacity:.5;cursor:not-allowed}pre{background:#f0f2f6;padding:14px;white-space:pre-wrap;word-break:break-word;max-height:350px;overflow:auto}
small{color:#555}
</style>
</head>
<body><main>
<h1>Images WordPress : hauteur maximale 1920 px</h1>
<p>Traite les JPEG, PNG et WebP de <code>wp-content/uploads</code>, en conservant leurs noms et leurs proportions. Traitement par lots de <?php echo BATCH_SIZE; ?> images maximum.</p>
<p><strong>Important :</strong> sauvegarde le dossier uploads avant le traitement réel. Les fichiers seront remplacés. Supprime ce script du serveur après usage.</p>
<label>Mot de passe défini dans <code>ACCESS_KEY</code><br><input id="password" type="password" autocomplete="off"></label><br>
<button id="preview">Simulation</button>
<button id="apply">Redimensionner réellement</button>
<button id="stop" disabled>Arrêter</button>
<p id="summary">En attente.</p>
<pre id="log"></pre>
<small>La simulation compte les images éligibles sans modification. Les miniatures WordPress et les métadonnées ne sont pas régénérées par ce script.</small>
</main>
<script>
const $ = id => document.getElementById(id);
let running = false;
function append(message) {
  const box = $('log');
  box.textContent += message + '\n';
  box.scrollTop = box.scrollHeight;
}
async function start(mode) {
  if (running || !$('password').value) return;
  if (mode === 'apply' && !confirm('Une sauvegarde externe de wp-content/uploads a-t-elle été effectuée ? Les images seront remplacées.')) return;
  running = true;
  ['preview','apply'].forEach(id => $(id).disabled = true);
  $('stop').disabled = false;
  $('log').textContent = '';
  let cursor = '', scans = 0, eligible = 0, changed = 0, saved = 0, errorCount = 0;
  const password = $('password').value;
  try {
    while (running) {
      const data = new FormData();
      data.append('password', password);
      data.append('mode', mode);
      data.append('cursor', cursor);
      const response = await fetch(location.pathname, {method:'POST',body:data,cache:'no-store'});
      const result = await response.json();
      if (!response.ok || result.error) throw new Error(result.error || 'Erreur HTTP ' + response.status);
      scans += result.checked;
      eligible += result.eligible;
      changed += result.changed;
      saved += result.saved;
      errorCount += result.errors.length;
      for (const error of result.errors) append('ERREUR : ' + error);
      $('summary').textContent = `Images examinées : ${scans} | > 1920 px : ${eligible} | modifiées : ${changed} | espace économisé : ${(saved/1024/1024).toFixed(1)} Mo | erreurs : ${errorCount}`;
      if (result.done) { append('Terminé.'); break; }
      if (cursor === result.cursor) throw new Error('Progression bloquée.');
      cursor = result.cursor;
    }
    if (!running) append('Arrêt demandé.');
  } catch(e) { append('ÉCHEC : ' + e.message); }
  finally {
    running = false;
    ['preview','apply'].forEach(id => $(id).disabled = false);
    $('stop').disabled = true;
  }
}
$('preview').onclick = () => start('preview');
$('apply').onclick = () => start('apply');
$('stop').onclick = () => { running = false; };
</script>
</body></html>
