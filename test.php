<?php
// ----------------------
// Enable error reporting for debugging
// ----------------------
ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

// ----------------------
// Load Parsedown (use version 1.x for PHP 5.6)
// ----------------------
require_once "Parsedown.php"; 
$Parsedown = new Parsedown();

// ----------------------
// 1️⃣ Repos configuration
// ----------------------
$repos = array(
    "android-sdk" => array("owner" => "mappls-api", "name" => "mappls-android-sdk", "branch" => "main", "title" => "Android SDK", "description" => "Android SDK for native mobile app development with mapping features"),
    "ios-sdk" => array("owner" => "mappls-api", "name" => "mappls-ios-sdk", "branch" => "main", "title" => "iOS SDK", "description" => "iOS SDK for native iPhone and iPad applications"),
    "web-sdk" => array("owner" => "mappls-api", "name" => "mappls-web-map-js", "branch" => "main", "title" => "Web SDK", "description" => "JavaScript SDK for web-based interactive maps"),
    "web-plugins" => array("owner" => "mappls-api", "name" => "mappls-web-plugins", "branch" => "main", "title" => "Web Plugins", "description" => "Additional plugins and widgets for web integration"),
    "rest-apis" => array("owner" => "mappls-api", "name" => "mappls-rest-apis", "branch" => "main", "title" => "REST APIs", "description" => "REST API documentation for server-side integration"),
    "app-widgets" => array("owner" => "mappls-api", "name" => "mappls-app-widgets", "branch" => "main", "title" => "App Widgets", "description" => "Ready-to-use widgets for various applications"),
);

// ----------------------
// 2️⃣ Selected repo and file
// ----------------------
$selectedRepoKey = isset($_GET['tab']) ? $_GET['tab'] : key($repos);
if (!isset($repos[$selectedRepoKey])) $selectedRepoKey = key($repos);

$file = isset($_GET['file']) ? basename($_GET['file']) : "README.md";
if (substr($file, -3) !== '.md') $file .= '.md';

$repo = $repos[$selectedRepoKey];

// ----------------------
// 3️⃣ GitHub GraphQL fetch
// ----------------------
function fetchMarkdownFiles($owner, $repo, $branch, $token) {
    $url = "https://api.github.com/graphql";

    $query = '{
      repository(owner: "' . $owner . '", name: "' . $repo . '") {
        object(expression: "' . $branch . ':") {
          ... on Tree {
            entries {
              name
              type
              path
            }
          }
        }
      }
    }';

    $payload = json_encode(array('query' => $query));

    $opts = array(
        "http" => array(
            "method" => "POST",
            "header" => "Content-Type: application/json\r\n" .
                        "Authorization: bearer " . $token . "\r\n" .
                        "User-Agent: PHPGraphQLClient\r\n",
            "content" => $payload
        )
    );

    $ctx = stream_context_create($opts);
    $response = @file_get_contents($url, false, $ctx);

    if ($response === false) {
        $error = error_get_last();
        trigger_error("GitHub API request failed: " . $error['message'], E_USER_WARNING);
        return array();
    }

    $data = json_decode($response, true);
    if (!$data || !isset($data['data']['repository']['object']['entries'])) {
        return array();
    }

    $files = array();
    foreach ($data['data']['repository']['object']['entries'] as $entry) {
        if ($entry['type'] === 'blob' && preg_match('/\.md$/i', $entry['name'])) {
            $files[] = array(
                'path' => $entry['path'],
                'filename' => $entry['name']
            );
        }
    }
    return $files;
}

// ----------------------
// 4️⃣ GitHub raw content fetch
// ----------------------
function fetchMarkdownContent($owner, $repo, $branch, $path) {
    $url = "https://raw.githubusercontent.com/$owner/$repo/$branch/$path";
    $content = @file_get_contents($url);
    if ($content === false) {
        $error = error_get_last();
        trigger_error("Failed to fetch raw content: " . $error['message'], E_USER_WARNING);
        return null;
    }
    return $content;
}

// ----------------------
// 5️⃣ Your GitHub Personal Access Token
// ----------------------
$githubToken = "YOUR_PERSONAL_ACCESS_TOKEN";

// ----------------------
// 6️⃣ Get files and content
// ----------------------
$files = fetchMarkdownFiles($repo['owner'], $repo['name'], $repo['branch'], $githubToken);

// Try to find selected file
$selectedFilePath = null;
foreach ($files as $f) {
    if ($f['filename'] === $file) $selectedFilePath = $f['path'];
}

$markdownContent = "";
if ($selectedFilePath) {
    $markdownContent = fetchMarkdownContent($repo['owner'], $repo['name'], $repo['branch'], $selectedFilePath);
}

// ----------------------
// 7️⃣ Render HTML
// ----------------------
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="UTF-8">
    <title><?php echo htmlspecialchars($repo['title']); ?></title>
</head>
<body>
    <h1><?php echo htmlspecialchars($repo['title']); ?></h1>
    <p><?php echo htmlspecialchars($repo['description']); ?></p>

    <nav>
        <?php foreach ($repos as $key => $r): ?>
            <a href="?tab=<?php echo $key; ?>" <?php if ($key === $selectedRepoKey) echo 'style="font-weight:bold"'; ?>>
                <?php echo htmlspecialchars($r['title']); ?>
            </a> |
        <?php endforeach; ?>
    </nav>

    <hr>

    <?php if ($markdownContent): ?>
        <div><?php echo $Parsedown->text($markdownContent); ?></div>
    <?php else: ?>
        <p>File not found or empty.</p>
    <?php endif; ?>
</body>
</html>
