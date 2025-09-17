<?php
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

require_once "Parsedown.php"; 
$Parsedown = new Parsedown();

$repos = [
    ["owner" => "mappls-api", "name" => "mappls-android-sdk", "branch" => "main"],
    ["owner" => "mappls-api", "name" => "mappls-ios-sdk", "branch" => "main"],
    ["owner" => "mappls-api", "name" => "mappls-web-map-js", "branch" => "main"],
    ["owner" => "mappls-api", "name" => "mappls-web-plugins", "branch" => "main"],
    ["owner" => "mappls-api", "name" => "mappls-rest-apis", "branch" => "main"],
    ["owner" => "mappls-api", "name" => "mappls-app-widgets", "branch" => "main"],
];

$selectedRepo = isset($_GET['repo']) ? intval($_GET['repo']) : -1;
$file = isset($_GET['file']) ? $_GET['file'] : "README.md";

function fetchRepoFileTree($owner, $repo, $branch) {
    $url = "https://api.github.com/repos/$owner/$repo/git/trees/$branch?recursive=1";
    $ctx = stream_context_create(["http" => ["user_agent" => "PHPDocsViewer"]]);
    $json = file_get_contents($url, false, $ctx);
    if (!$json) return [];
    $data = json_decode($json, true);
    $files = [];
    foreach ($data["tree"] as $item) {
        if ($item["type"] == "blob" 
            && preg_match('/\.md$/i', $item["path"]) 
            && stripos($item["path"], "changelog") === false // ignore changelog
        ) {
            $files[] = $item["path"];
        }
    }
    return $files;
}


function fetchMarkdownFromGitHub($owner, $repo, $branch, $filePath) {
    $url = "https://raw.githubusercontent.com/$owner/$repo/$branch/$filePath";
    $ctx = stream_context_create(["http" => ["user_agent" => "PHPDocsViewer"]]);
    $content = @file_get_contents($url, false, $ctx);
    return $content ?: "# Error\nCould not load **$filePath** from $repo.";
}
?>
<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Docs Viewer</title>
    <style>
        body { display: flex; font-family: Arial; margin: 0; }
        .sidebar { width: 250px; background: #f4f4f4; padding: 15px; overflow-y: auto; }
        .content { flex: 1; padding: 20px; overflow-y: auto; }
        .repo-panel { margin-bottom: 10px; }
        .repo-panel a { display: block; padding: 10px; background: #ddd; margin-bottom: 5px; text-decoration: none; }
        .repo-panel a:hover { background: #bbb; }
        ul { list-style: none; padding-left: 15px; }
    </style>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

</head>
<body>
<div class="sidebar">
    <h2>Repositories</h2>
    <?php foreach ($repos as $i => $repo): ?>
        <div class="repo-panel">
            <a href="?repo=<?php echo $i; ?>"><?php echo htmlspecialchars($repo["name"]); ?></a>
        </div>
        <?php if ($selectedRepo === $i): ?>
            <ul>
                <?php 
                $files = fetchRepoFileTree($repo["owner"], $repo["name"], $repo["branch"]);
                foreach ($files as $f): ?>
                    <li><a href="?repo=<?php echo $i; ?>&file=<?php echo urlencode($f); ?>"><?php echo htmlspecialchars($f); ?></a></li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    <?php endforeach; ?>
</div>

<div class="content">
    <?php
    if ($selectedRepo >= 0) {
        $repo = $repos[$selectedRepo];
        $mdContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);

        $baseUrl = "?" . http_build_query(["repo" => $selectedRepo]);
        $mdContent = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($baseUrl) {
            return "](" . $baseUrl . "&file=" . urlencode($m[1]) . ")";
        }, $mdContent);

        echo $Parsedown->text($mdContent);
    } else {
        echo "<h2>Welcome</h2><p>Select a repository from the left.</p>";
    }
    ?>
</div>
</body>
</html>
