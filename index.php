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
            && stripos($item["path"], "changelog") === false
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

function buildFileTree($files) {
    $tree = [];
    foreach ($files as $file) {
        $parts = explode('/', $file);
        $current = &$tree;
        for ($i = 0; $i < count($parts); $i++) {
            $part = $parts[$i];
            if ($i == count($parts) - 1) {
                // It's a file
                $current['_files'][] = ['name' => $part, 'path' => $file];
            } else {
                // It's a directory
                if (!isset($current[$part])) {
                    $current[$part] = [];
                }
                $current = &$current[$part];
            }
        }
    }
    return $tree;
}

function renderFileTree($tree, $repoIndex, $currentPath = '', $level = 0) {
    $html = '';
    
    // Sort directories first, then files
    ksort($tree);
    
    foreach ($tree as $key => $value) {
        if ($key === '_files') {
            // Render files
            foreach ($value as $file) {
                $isActive = (isset($_GET['file']) && $_GET['file'] === $file['path']) ? 'active' : '';
                $html .= '<li class="file-item ' . $isActive . '">';
                $html .= '<a href="?repo=' . $repoIndex . '&file=' . urlencode($file['path']) . '">';
                $html .= '<i class="icon-file"></i>' . htmlspecialchars($file['name']);
                $html .= '</a></li>';
            }
        } else {
            // Render directory
            $html .= '<li class="folder-item">';
            $html .= '<span class="folder-toggle" onclick="toggleFolder(this)">';
            $html .= '<i class="icon-folder"></i>' . htmlspecialchars($key);
            $html .= '</span>';
            $html .= '<ul class="folder-content" style="display: none;">';
            $html .= renderFileTree($value, $repoIndex, $currentPath . $key . '/', $level + 1);
            $html .= '</ul></li>';
        }
    }
    
    return $html;
}

// Keep your original simple file listing approach
function renderSimpleFileList($files, $repoIndex) {
    $html = '<ul class="file-tree">';
    
    // Build nested structure
    $tree = buildFileTree($files);
    $html .= renderFileTree($tree, $repoIndex);
    
    $html .= '</ul>';
    return $html;
}

function extractHeadings($markdown) {
    $headings = [];
    $lines = explode("\n", $markdown);
    
    foreach ($lines as $line) {
        if (preg_match('/^(#{1,6})\s+(.+)$/', trim($line), $matches)) {
            $level = strlen($matches[1]);
            $text = trim($matches[2]);
            $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', $text));
            $headings[] = [
                'level' => $level,
                'text' => $text,
                'id' => $id
            ];
        }
    }
    
    return $headings;
}

function renderTableOfContents($headings) {
    if (empty($headings)) return '';
    
    $html = '<div class="toc-container">';
    $html .= '<h4><i class="icon-list"></i> Table of Contents</h4>';
    $html .= '<ul class="toc-list">';
    
    foreach ($headings as $heading) {
        $indent = str_repeat('&nbsp;&nbsp;', ($heading['level'] - 1) * 2);
        $html .= '<li class="toc-level-' . $heading['level'] . '">';
        $html .= $indent . '<a href="#' . $heading['id'] . '">' . htmlspecialchars($heading['text']) . '</a>';
        $html .= '</li>';
    }
    
    $html .= '</ul></div>';
    return $html;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mappls API Documentation</title>
    
    <!-- Daux.io inspired styles -->
    <style>
        * { box-sizing: border-box; }
        
        body {
            margin: 0;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8f9fa;
            color: #333;
            line-height: 1.6;
        }
        
        .header {
            background: #2c3e50;
            color: white;
            padding: 1rem 2rem;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 100;
        }
        
        .header h1 {
            margin: 0;
            font-size: 1.5rem;
            font-weight: 300;
        }
        
        .main-container {
            display: flex;
            min-height: calc(100vh - 80px);
        }
        
        .sidebar {
            width: 300px;
            background: white;
            border-right: 1px solid #e1e8ed;
            overflow-y: auto;
            position: sticky;
            top: 80px;
            height: calc(100vh - 80px);
        }
        
        .sidebar-header {
            padding: 1.5rem 1rem 1rem;
            background: #34495e;
            color: white;
            font-weight: 600;
            margin-bottom: 0;
        }
        
        .repo-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .repo-item {
            border-bottom: 1px solid #e1e8ed;
        }
        
        .repo-link {
            display: block;
            padding: 0.75rem 1rem;
            text-decoration: none;
            color: #2c3e50;
            background: white;
            transition: all 0.3s ease;
            font-weight: 500;
        }
        
        .repo-link:hover {
            background: #3498db;
            color: white;
        }
        
        .repo-link.active {
            background: #3498db;
            color: white;
            border-left: 4px solid #2980b9;
        }
        
        .file-tree {
            list-style: none;
            padding: 0;
            margin: 0;
            background: #f8f9fa;
        }
        
        .file-tree ul {
            list-style: none;
            padding-left: 1rem;
            margin: 0;
        }
        
        .folder-item, .file-item {
            border-bottom: 1px solid #e9ecef;
        }
        
        .folder-toggle {
            display: block;
            padding: 0.5rem 1rem;
            cursor: pointer;
            user-select: none;
            color: #6c757d;
            font-weight: 500;
        }
        
        .folder-toggle:hover {
            background: #e9ecef;
            color: #495057;
        }
        
        .file-item a {
            display: block;
            padding: 0.5rem 1rem 0.5rem 2rem;
            text-decoration: none;
            color: #6c757d;
            font-size: 0.9rem;
        }
        
        .file-item a:hover {
            background: #e9ecef;
            color: #495057;
        }
        
        .file-item.active a {
            background: #e3f2fd;
            color: #1976d2;
            border-left: 3px solid #2196f3;
        }
        
        .content-area {
            flex: 1;
            display: flex;
        }
        
        .main-content {
            flex: 1;
            padding: 2rem;
            min-width: 0;
            overflow-x: auto;
        }
        
        .toc-sidebar {
            width: 250px;
            background: white;
            border-left: 1px solid #e1e8ed;
            position: sticky;
            top: 80px;
            height: calc(100vh - 80px);
            overflow-y: auto;
            padding: 1rem;
            flex-shrink: 0;
        }
        
        .toc-container h4 {
            color: #2c3e50;
            font-size: 0.9rem;
            font-weight: 600;
            margin-bottom: 1rem;
            text-transform: uppercase;
            letter-spacing: 1px;
        }
        
        .toc-list {
            list-style: none;
            padding: 0;
            margin: 0;
        }
        
        .toc-list li {
            margin-bottom: 0.25rem;
        }
        
        .toc-list a {
            color: #6c757d;
            text-decoration: none;
            font-size: 0.85rem;
            display: block;
            padding: 0.25rem 0;
            transition: color 0.3s ease;
        }
        
        .toc-list a:hover {
            color: #3498db;
        }
        
        .breadcrumb {
            background: #ecf0f1;
            padding: 0.75rem 2rem;
            font-size: 0.9rem;
            color: #7f8c8d;
        }
        
        .breadcrumb a {
            color: #3498db;
            text-decoration: none;
        }
        
        .welcome-screen {
            text-align: center;
            padding: 4rem 2rem;
            color: #7f8c8d;
        }
        
        .welcome-screen h2 {
            color: #2c3e50;
            margin-bottom: 1rem;
        }
        
        /* Icon styles */
        .icon-folder:before { content: "📁 "; }
        .icon-file:before { content: "📄 "; }
        .icon-list:before { content: "📋 "; }
        
        /* Markdown content styling */
        .markdown-content h1, .markdown-content h2, .markdown-content h3,
        .markdown-content h4, .markdown-content h5, .markdown-content h6 {
            color: #2c3e50;
            margin-top: 2rem;
            margin-bottom: 1rem;
        }
        
        .markdown-content h1 { border-bottom: 2px solid #3498db; padding-bottom: 0.5rem; }
        .markdown-content h2 { border-bottom: 1px solid #bdc3c7; padding-bottom: 0.3rem; }
        
        .markdown-content pre {
            background: #2c3e50;
            color: #ecf0f1;
            padding: 1rem;
            border-radius: 4px;
            overflow-x: auto;
        }
        
        .markdown-content code {
            /* background: #ecf0f1; */
            padding: 0.2rem 0.4rem;
            border-radius: 3px;
            font-size: 0.9em;
        }
        
        .markdown-content blockquote {
            border-left: 4px solid #3498db;
            margin: 1rem 0;
            padding: 0.5rem 1rem;
            background: #f8f9fa;
        }
        
        .markdown-content table {
            border-collapse: collapse;
            width: 100%;
            margin: 1rem 0;
        }
        
        .markdown-content th, .markdown-content td {
            border: 1px solid #bdc3c7;
            padding: 0.5rem;
            text-align: left;
        }
        
        .markdown-content th {
            background: #34495e;
            color: white;
        }
        
        @media (max-width: 1200px) {
            .toc-sidebar { display: none; }
            .main-content { min-width: auto; }
        }
        
        @media (max-width: 768px) {
            .sidebar { width: 100%; height: auto; position: relative; }
            .main-container { flex-direction: column; }
            .content-area { flex-direction: column; }
        }
    </style>
</head>
<body>

<div class="header">
    <h1>📚 Mappls API Documentation</h1>
</div>

<?php if ($selectedRepo >= 0): ?>
<div class="breadcrumb">
    <a href="?">Home</a> / <?php echo htmlspecialchars($repos[$selectedRepo]["name"]); ?>
    <?php if ($file !== "README.md"): ?>
        / <?php echo htmlspecialchars($file); ?>
    <?php endif; ?>
</div>
<?php endif; ?>

<div class="main-container">
    <div class="sidebar">
        <div class="sidebar-header">
            📦 Repositories
        </div>
        <ul class="repo-list">
            <?php foreach ($repos as $i => $repo): ?>
                <li class="repo-item">
                    <a href="?repo=<?php echo $i; ?>" 
                       class="repo-link <?php echo ($selectedRepo === $i) ? 'active' : ''; ?>">
                        <?php echo htmlspecialchars($repo["name"]); ?>
                    </a>
                </li>
                <?php if ($selectedRepo === $i): ?>
                    <li>
                        <?php 
                        $files = fetchRepoFileTree($repo["owner"], $repo["name"], $repo["branch"]);
                        echo renderSimpleFileList($files, $i);
                        ?>
                    </li>
                <?php endif; ?>
            <?php endforeach; ?>
        </ul>
    </div>

    <div class="content-area">
        <div class="main-content">
            <?php
            if ($selectedRepo >= 0) {
                $repo = $repos[$selectedRepo];
                $mdContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);

                // Fix internal markdown links
                $baseUrl = "?" . http_build_query(["repo" => $selectedRepo]);
                $mdContent = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($baseUrl) {
                    return "](" . $baseUrl . "&file=" . urlencode($m[1]) . ")";
                }, $mdContent);

                // Add IDs to headings for TOC linking
                $mdContent = preg_replace_callback('/^(#{1,6})\s+(.+)$/m', function($matches) {
                    $level = strlen($matches[1]);
                    $text = trim($matches[2]);
                    $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', $text));
                    return $matches[1] . ' <span id="' . $id . '">' . $text . '</span>';
                }, $mdContent);

                echo '<div class="markdown-content">' . $Parsedown->text($mdContent) . '</div>';
            } else {
                echo '<div class="welcome-screen">';
                echo '<h2>Welcome to Mappls API Documentation</h2>';
                echo '<p>Select a repository from the left sidebar to browse documentation.</p>';
                echo '<p>Available repositories:</p>';
                echo '<ul style="text-align: left; display: inline-block;">';
                foreach ($repos as $repo) {
                    echo '<li>' . htmlspecialchars($repo["name"]) . '</li>';
                }
                echo '</ul></div>';
            }
            ?>
        </div>
    </div>

    <?php if ($selectedRepo >= 0): ?>
    <div class="toc-sidebar">
        <?php
        $repo = $repos[$selectedRepo];
        $mdContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);
        $headings = extractHeadings($mdContent);
        echo renderTableOfContents($headings);
        ?>
    </div>
    <?php endif; ?>
</div>

<script>
function toggleFolder(element) {
    const folderContent = element.nextElementSibling;
    const icon = element.querySelector('i');
    
    if (folderContent.style.display === 'none' || !folderContent.style.display) {
        folderContent.style.display = 'block';
        icon.textContent = '📂 ';
    } else {
        folderContent.style.display = 'none';
        icon.textContent = '📁 ';
    }
}

// Auto-expand folders containing the active file
document.addEventListener('DOMContentLoaded', function() {
    const activeFile = document.querySelector('.file-item.active');
    if (activeFile) {
        let parent = activeFile.parentElement;
        while (parent && !parent.classList.contains('sidebar')) {
            if (parent.classList.contains('folder-content')) {
                parent.style.display = 'block';
                const toggle = parent.previousElementSibling;
                if (toggle && toggle.classList.contains('folder-toggle')) {
                    const icon = toggle.querySelector('i');
                    if (icon) icon.textContent = '📂 ';
                }
            }
            parent = parent.parentElement;
        }
    }
});

// Smooth scroll for TOC links
document.querySelectorAll('.toc-list a').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});
</script>

</body>
</html>