<?php
// ini_set('display_errors', 1);
// error_reporting(E_ALL);

require_once "Parsedown.php"; 
$Parsedown = new Parsedown();

$repos = [
    ["owner" => "mappls-api", "name" => "mappls-android-sdk", "branch" => "main", "title" => "Android SDK", "description" => "Android SDK for native mobile app development with mapping features", "slug" => "android"],
    ["owner" => "mappls-api", "name" => "mappls-ios-sdk", "branch" => "main", "title" => "iOS SDK", "description" => "iOS SDK for native iPhone and iPad applications", "slug" => "ios"],
    ["owner" => "mappls-api", "name" => "mappls-web-map-js", "branch" => "main", "title" => "Web SDK", "description" => "JavaScript SDK for web-based interactive maps", "slug" => "web"],
    ["owner" => "mappls-api", "name" => "mappls-web-plugins", "branch" => "main", "title" => "Web Plugins", "description" => "Additional plugins and widgets for web integration", "slug" => "plugins"],
    ["owner" => "mappls-api", "name" => "mappls-rest-apis", "branch" => "main", "title" => "REST APIs", "description" => "REST API documentation for server-side integration", "slug" => "rest"],
    ["owner" => "mappls-api", "name" => "mappls-app-widgets", "branch" => "main", "title" => "App Widgets", "description" => "Ready-to-use widgets for various applications", "slug" => "widgets"],
];

// Parse URL path
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$pathParts = array_filter(explode('/', $path));
$selectedRepo = -1;
$file = "README.md";

// Handle new URL structure
if (!empty($pathParts)) {
    $repoSlug = $pathParts[0];
    foreach ($repos as $index => $repo) {
        if ($repo['slug'] === $repoSlug) {
            $selectedRepo = $index;
            break;
        }
    }
    
    // Get file path from remaining parts
    if ($selectedRepo >= 0 && count($pathParts) > 1) {
        $fileParts = array_slice($pathParts, 1);
        $file = implode('/', $fileParts) . '.md';
    }
}

// Handle legacy URL format for backward compatibility
if ($selectedRepo === -1 && isset($_GET['repo'])) {
    $selectedRepo = intval($_GET['repo']);
}
if (isset($_GET['file'])) {
    $file = $_GET['file'];
}

$isAjax = isset($_GET['ajax']);

if ($isAjax && $selectedRepo >= 0) {
    header('Content-Type: application/json');
    
    if (isset($_GET['action'])) {
        switch ($_GET['action']) {
            case 'getFiles':
                $files = fetchRepoFileTree($repos[$selectedRepo]["owner"], $repos[$selectedRepo]["name"], $repos[$selectedRepo]["branch"]);
                echo json_encode($files);
                exit;
                
            case 'getContent':
                $repo = $repos[$selectedRepo];
                $content = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);
                
                // Update internal links to use new URL structure
                $content = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($repo) {
                    $filePath = str_replace('.md', '', $m[1]);
                    return "](" . $repo['slug'] . "/" . $filePath . ")";
                }, $content);
                
                $content = preg_replace_callback('/^(#{1,6})\s+(.+)$/m', function($matches) {
                    $level = strlen($matches[1]);
                    $text = trim($matches[2]);
                    $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', $text));
                    return $matches[1] . ' <span id="' . $id . '">' . $text . '</span>';
                }, $content);
                
                $htmlContent = $Parsedown->text($content);
                $headings = extractHeadings($content);
                
                echo json_encode([
                    'content' => $htmlContent,
                    'headings' => $headings,
                    'file' => $file,
                    'repo' => $repo
                ]);
                exit;
        }
    }
    
    $repo = $repos[$selectedRepo];
    $content = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);
    echo $content;
    exit;
}

function fetchRepoFileTree($owner, $repo, $branch) {
    $url = "https://api.github.com/repos/$owner/$repo/git/trees/$branch?recursive=1";
    $ctx = stream_context_create(["http" => ["user_agent" => "PHPDocsViewer"]]);
    $json = @file_get_contents($url, false, $ctx);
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
    
    if (!$content) {
        return "# Error\nCould not load **$filePath** from $repo.";
    }
    
    $headerPattern = '/^##\s*\*\*Important Note\*\*.*?(?=^#[^#]|\Z)/ms';
    $content = preg_replace($headerPattern, '', $content);
    
    $footerPattern = '/For any queries and support, please contact:.*$/s';
    $content = preg_replace($footerPattern, '', $content);
    
    $content = preg_replace('/\n\s*\n\s*\n/', "\n\n", $content);
    $content = trim($content);
    
    return $content;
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

function getDisplayName($filePath) {
    $fileName = basename($filePath);
    
    // If it's README.md, use the folder name
    if (strtolower($fileName) === 'readme.md') {
        $folderName = basename(dirname($filePath));
        return $folderName === '.' ? 'Getting Started' : ucwords(str_replace(['-', '_'], ' ', $folderName));
    }
    
    // Remove .md extension and format name
    $name = preg_replace('/\.md$/i', '', $fileName);
    return ucwords(str_replace(['-', '_'], ' ', $name));
}

function getUrlPath($repoSlug, $filePath) {
    $pathWithoutExt = preg_replace('/\.md$/i', '', $filePath);
    return $repoSlug . '/' . $pathWithoutExt;
}

// Get current page data for initial load
$currentFiles = [];
$currentContent = '';
$currentHeadings = [];

if ($selectedRepo >= 0) {
    $currentFiles = fetchRepoFileTree($repos[$selectedRepo]["owner"], $repos[$selectedRepo]["name"], $repos[$selectedRepo]["branch"]);
    $repo = $repos[$selectedRepo];
    $currentContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);
    
    // Process content
    $currentContent = preg_replace_callback('/\]\(([^)]+\.md)\)/i', function ($m) use ($repo) {
        $filePath = str_replace('.md', '', $m[1]);
        return "](" . $repo['slug'] . "/" . $filePath . ")";
    }, $currentContent);
    
    $currentContent = preg_replace_callback('/^(#{1,6})\s+(.+)$/m', function($matches) {
        $level = strlen($matches[1]);
        $text = trim($matches[2]);
        $id = strtolower(preg_replace('/[^a-z0-9]+/', '-', $text));
        return $matches[1] . ' <span id="' . $id . '">' . $text . '</span>';
    }, $currentContent);
    
    $currentHeadings = extractHeadings($currentContent);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $selectedRepo >= 0 ? $repos[$selectedRepo]["title"] . " - Mappls Documentation" : "Mappls API Documentation"; ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --primary-color: #ff6b35;
            --primary-dark: #e85a2b;
            --secondary-color: #2d3748;
            --accent-color: #4299e1;
            --bg-primary: #ffffff;
            --bg-secondary: #f8fafc;
            --bg-tertiary: #edf2f7;
            --text-primary: #2d3748;
            --text-secondary: #718096;
            --text-muted: #a0aec0;
            --border-color: #e2e8f0;
            --border-light: #f1f5f9;
            --shadow-sm: 0 1px 3px 0 rgba(0, 0, 0, 0.1), 0 1px 2px 0 rgba(0, 0, 0, 0.06);
            --shadow-md: 0 4px 6px -1px rgba(0, 0, 0, 0.1), 0 2px 4px -1px rgba(0, 0, 0, 0.06);
            --shadow-lg: 0 10px 15px -3px rgba(0, 0, 0, 0.1), 0 4px 6px -2px rgba(0, 0, 0, 0.05);
            --gradient-primary: linear-gradient(135deg, #ff6b35 0%, #f093fb 100%);
            --gradient-secondary: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
        }

        body {
            font-family: 'Inter', -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif;
            background: var(--bg-primary);
            color: var(--text-primary);
            line-height: 1.6;
            overflow-x: hidden;
        }

        /* Header Styles */
        .header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-bottom: 1px solid var(--border-light);
            position: sticky;
            top: 0;
            z-index: 1000;
            transition: all 0.3s ease;
        }

        .header-content {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 24px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            height: 72px;
        }

        .logo {
            display: flex;
            align-items: center;
            gap: 12px;
            text-decoration: none;
        }

        .logo img {
            height: 32px;
            width: auto;
        }

        .logo-text {
            font-size: 24px;
            font-weight: 700;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .nav-tabs {
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .nav-tab {
            padding: 8px 16px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--text-secondary);
            font-weight: 500;
            font-size: 14px;
            transition: all 0.2s ease;
            position: relative;
            overflow: hidden;
        }

        .nav-tab:hover {
            color: var(--primary-color);
            background: rgba(255, 107, 53, 0.1);
        }

        .nav-tab.active {
            color: var(--primary-color);
            background: rgba(255, 107, 53, 0.1);
        }

        .nav-tab.cta {
            background: var(--gradient-primary);
            color: white;
            font-weight: 600;
            border-radius: 20px;
            padding: 8px 20px;
        }

        .nav-tab.cta:hover {
            transform: translateY(-2px);
            box-shadow: var(--shadow-lg);
        }

        .search-container {
            position: relative;
            width: 300px;
        }

        .search-input {
            width: 100%;
            padding: 12px 16px 12px 44px;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            font-size: 14px;
            background: var(--bg-secondary);
            transition: all 0.3s ease;
        }

        .search-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 3px rgba(255, 107, 53, 0.1);
            background: white;
        }

        .search-icon {
            position: absolute;
            left: 16px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--text-muted);
            font-size: 16px;
        }

        .search-results {
            position: absolute;
            top: 100%;
            left: 0;
            right: 0;
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 12px;
            box-shadow: var(--shadow-lg);
            max-height: 400px;
            overflow-y: auto;
            z-index: 1001;
            margin-top: 4px;
            display: none;
        }

        .search-result {
            padding: 12px 16px;
            cursor: pointer;
            border-bottom: 1px solid var(--border-light);
        }

        .search-result:hover {
            background: var(--bg-secondary);
        }

        .search-result:last-child {
            border-bottom: none;
        }

        .search-result-title {
            font-weight: 600;
            color: var(--text-primary);
            margin-bottom: 4px;
        }

        .search-result-path {
            font-size: 12px;
            color: var(--text-muted);
        }

        .search-result-snippet {
            font-size: 12px;
            color: var(--text-secondary);
            margin-top: 4px;
            opacity: 0.8;
        }

        /* Main Layout */
        .main-layout {
            display: flex;
            min-height: calc(100vh - 72px);
            max-width: 1400px;
            margin: 0 auto;
        }

        /* Sidebar */
        .sidebar {
            width: 280px;
            background: var(--bg-secondary);
            border-right: 1px solid var(--border-light);
            overflow-y: auto;
            height: calc(100vh - 72px);
            position: sticky;
            top: 72px;
        }

        .sidebar-header {
            padding: 24px;
            border-bottom: 1px solid var(--border-light);
            background: white;
        }

        .sidebar-title {
            font-size: 18px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 8px;
        }

        .filter-input {
            width: 100%;
            padding: 8px 12px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            background: white;
        }

        .filter-input:focus {
            outline: none;
            border-color: var(--primary-color);
            box-shadow: 0 0 0 2px rgba(255, 107, 53, 0.1);
        }

        .nav-section {
            padding: 16px 0;
        }

        .nav-section-title {
            font-size: 12px;
            font-weight: 600;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            padding: 0 24px 12px;
        }

        .nav-list {
            list-style: none;
        }

        .nav-item {
            margin: 2px 16px;
        }

        .nav-link {
            display: flex;
            align-items: center;
            padding: 10px 16px;
            border-radius: 8px;
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 14px;
            font-weight: 500;
            transition: all 0.2s ease;
            position: relative;
        }

        .nav-link:hover {
            background: rgba(255, 107, 53, 0.1);
            color: var(--primary-color);
        }

        .nav-link.active {
            background: var(--primary-color);
            color: white;
            font-weight: 600;
        }

        .repo-link {
            display: block;
            padding: 16px 24px;
            text-decoration: none;
            color: var(--text-primary);
            font-weight: 600;
            border-bottom: 1px solid var(--border-light);
            transition: all 0.2s ease;
        }

        .repo-link:hover {
            background: rgba(255, 107, 53, 0.05);
            color: var(--primary-color);
        }

        /* Content Area */
        .content-wrapper {
            flex: 1;
            display: flex;
            background: white;
        }

        .main-content {
            flex: 1;
            padding: 32px;
            overflow-x: auto;
        }

        .welcome-screen {
            text-align: center;
            padding: 80px 32px;
        }

        .welcome-title {
            font-size: 48px;
            font-weight: 700;
            background: var(--gradient-primary);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
            margin-bottom: 16px;
        }

        .welcome-subtitle {
            font-size: 20px;
            color: var(--text-secondary);
            margin-bottom: 48px;
            max-width: 600px;
            margin-left: auto;
            margin-right: auto;
        }

        .repo-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(320px, 1fr));
            gap: 24px;
            max-width: 1000px;
            margin: 0 auto;
        }

        .repo-card {
            background: white;
            border: 1px solid var(--border-color);
            border-radius: 16px;
            padding: 32px;
            text-decoration: none;
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }

        .repo-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            right: 0;
            height: 4px;
            background: var(--gradient-primary);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.3s ease;
        }

        .repo-card:hover::before {
            transform: scaleX(1);
        }

        .repo-card:hover {
            transform: translateY(-8px);
            box-shadow: var(--shadow-lg);
            border-color: rgba(255, 107, 53, 0.2);
        }

        .repo-card-title {
            font-size: 20px;
            font-weight: 700;
            color: var(--text-primary);
            margin-bottom: 12px;
        }

        .repo-card-description {
            color: var(--text-secondary);
            line-height: 1.6;
        }

        /* Table of Contents */
        .toc-sidebar {
            width: 280px;
            border-left: 1px solid var(--border-light);
            background: var(--bg-secondary);
            padding: 32px 0;
            height: calc(100vh - 72px);
            overflow-y: auto;
            position: sticky;
            top: 72px;
        }

        .toc-wrapper {
            padding: 0 24px;
        }

        .toc-title {
            font-size: 12px;
            font-weight: 700;
            color: var(--text-muted);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 16px;
        }

        .toc-list {
            list-style: none;
        }

        .toc-item {
            margin-bottom: 8px;
        }

        .toc-link {
            display: block;
            padding: 6px 12px;
            border-radius: 6px;
            text-decoration: none;
            color: var(--text-secondary);
            font-size: 14px;
            transition: all 0.2s ease;
            border-left: 2px solid transparent;
        }

        .toc-link:hover {
            background: rgba(255, 107, 53, 0.1);
            color: var(--primary-color);
            border-left-color: var(--primary-color);
        }

        .toc-item.level-2 .toc-link {
            padding-left: 20px;
            font-size: 13px;
        }

        .toc-item.level-3 .toc-link {
            padding-left: 28px;
            font-size: 12px;
        }

        .toc-item.level-4 .toc-link {
            padding-left: 36px;
            font-size: 12px;
        }

        /* Markdown Content */
        .markdown-content {
            max-width: none;
            line-height: 1.7;
        }

        .markdown-content h1 {
            font-size: 32px;
            font-weight: 700;
            color: var(--text-primary);
            margin: 32px 0 16px;
            padding-bottom: 12px;
            border-bottom: 2px solid var(--border-light);
        }

        .markdown-content h2 {
            font-size: 24px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 28px 0 16px;
            padding-bottom: 8px;
            border-bottom: 1px solid var(--border-light);
        }

        .markdown-content h3 {
            font-size: 20px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 24px 0 12px;
        }

        .markdown-content h4 {
            font-size: 18px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 20px 0 8px;
        }

        .markdown-content h5, .markdown-content h6 {
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
            margin: 16px 0 8px;
        }

        .markdown-content p {
            margin-bottom: 16px;
            color: var(--text-secondary);
        }

        .markdown-content ul, .markdown-content ol {
            margin-bottom: 16px;
            padding-left: 24px;
        }

        .markdown-content li {
            margin-bottom: 8px;
            color: var(--text-secondary);
        }

        .markdown-content code {
            background: var(--bg-tertiary);
            padding: 2px 6px;
            border-radius: 4px;
            font-family: 'Monaco', 'Consolas', monospace;
            font-size: 14px;
            color: var(--primary-color);
        }

        .markdown-content pre {
            background: var(--secondary-color);
            color: #f8f8f2;
            padding: 20px;
            border-radius: 12px;
            overflow-x: auto;
            margin: 20px 0;
            box-shadow: var(--shadow-md);
        }

        .markdown-content pre code {
            background: none;
            padding: 0;
            color: inherit;
        }

        .markdown-content blockquote {
            border-left: 4px solid var(--primary-color);
            background: rgba(255, 107, 53, 0.05);
            padding: 16px 20px;
            margin: 20px 0;
            border-radius: 0 8px 8px 0;
        }

        .markdown-content a {
            color: var(--primary-color);
            text-decoration: none;
            font-weight: 500;
        }

        .markdown-content a:hover {
            text-decoration: underline;
        }

        .markdown-content table {
            width: 100%;
            border-collapse: collapse;
            margin: 20px 0;
            border-radius: 8px;
            overflow: hidden;
            box-shadow: var(--shadow-sm);
        }

        .markdown-content th {
            background: var(--bg-tertiary);
            padding: 12px;
            text-align: left;
            font-weight: 600;
            color: var(--text-primary);
        }

        .markdown-content td {
            padding: 12px;
            border-bottom: 1px solid var(--border-light);
            color: var(--text-secondary);
        }

        .markdown-content tr:last-child td {
            border-bottom: none;
        }

        /* Loading States */
        .loading {
            display: inline-block;
            width: 20px;
            height: 20px;
            border: 3px solid rgba(255, 107, 53, 0.3);
            border-radius: 50%;
            border-top-color: var(--primary-color);
            animation: spin 1s ease-in-out infinite;
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .loading-content {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 12px;
            padding: 60px;
            color: var(--text-muted);
        }

        /* Animations */
        @keyframes slideIn {
            from {
                opacity: 0;
                transform: translateY(20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }

        @keyframes fadeIn {
            from { opacity: 0; }
            to { opacity: 1; }
        }

        .slide-in {
            animation: slideIn 0.5s ease-out;
        }

        .fade-in {
            animation: fadeIn 0.3s ease-out;
        }

        /* Responsive Design */
        @media (max-width: 1200px) {
            .toc-sidebar {
                display: none;
            }
        }

        @media (max-width: 768px) {
            .header-content {
                flex-wrap: wrap;
                height: auto;
                padding: 16px;
            }
            
            .nav-tabs {
                order: 3;
                width: 100%;
                margin-top: 16px;
                overflow-x: auto;
                gap: 4px;
            }
            
            .search-container {
                width: 200px;
            }
            
            .sidebar {
                width: 250px;
            }
            
            .main-content {
                padding: 16px;
            }
            
            .welcome-title {
                font-size: 32px;
            }
            
            .repo-grid {
                grid-template-columns: 1fr;
            }
        }

        .hidden {
            display: none !important;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header class="header">
        <div class="header-content">
            <a href="/" class="logo">
                <img src="https://developer.mappls.com/img/mappls-logo.svg" alt="Mappls API" height="32" width="121">
            </a>
            
            <div class="nav-tabs">
                <a href="/" class="nav-tab <?php echo $selectedRepo === -1 ? 'active' : ''; ?>">Home</a>
                <a href="/web" class="nav-tab <?php echo $selectedRepo === 2 ? 'active' : ''; ?>">Web SDK</a>
                <a href="/android" class="nav-tab <?php echo $selectedRepo === 0 ? 'active' : ''; ?>">Android SDK</a>
                <a href="/ios" class="nav-tab <?php echo $selectedRepo === 1 ? 'active' : ''; ?>">iOS SDK</a>
                <a href="/rest" class="nav-tab <?php echo $selectedRepo === 4 ? 'active' : ''; ?>">REST APIs</a>
                <a href="https://auth.mappls.com/console" target="_blank" rel="noopener noreferrer" class="nav-tab">Login<svg width="13.5" height="13.5" aria-hidden="true" viewBox="0 0 24 24" class="iconExternalLink_I5OW"><path fill="currentColor" d="M21 13v10h-21v-19h12v2h-10v15h17v-8h2zm3-12h-10.988l4.035 4-6.977 7.07 2.828 2.828 6.977-7.07 4.125 4.172v-11z"></path></svg></a>
                <a href="https://auth.mappls.com/console?process=signup" target="_blank" rel="noopener noreferrer" class="nav-tab" style="border: 1px solid #f18f4a; border-radius: 35px; color: #f18f4a; margin-right: 0; padding: 6px 25px;">Signup <svg width="13.5" height="13.5" aria-hidden="true" viewBox="0 0 24 24" class="iconExternalLink_I5OW"><path fill="currentColor" d="M21 13v10h-21v-19h12v2h-10v15h17v-8h2zm3-12h-10.988l4.035 4-6.977 7.07 2.828 2.828 6.977-7.07 4.125 4.172v-11z"></path></svg></a>
            </div>
            
            <div class="search-container">
                <span class="search-icon">🔍</span>
                <input type="text" class="search-input" id="globalSearch" placeholder="Search documentation..." onkeyup="performSearch()" />
                <div id="searchResults" class="search-results"></div>
            </div>
        </div>
    </header>

    <!-- Main Layout -->
    <div class="main-layout">
        <!-- Sidebar -->
        <nav class="sidebar">
            <div class="sidebar-header">
                <div class="sidebar-title">
                    <?php echo $selectedRepo >= 0 ? $repos[$selectedRepo]["title"] : "Repositories"; ?>
                </div>
                <?php if ($selectedRepo >= 0): ?>
                    <input type="text" class="filter-input" id="folderSearch" placeholder="Filter files..." onkeyup="filterFiles()" />
                <?php endif; ?>
            </div>
            
            <div class="sidebar-content">
                <?php if ($selectedRepo < 0): ?>
                    <!-- Repository List -->
                    <?php foreach ($repos as $i => $repo): ?>
                        <a href="/<?php echo $repo['slug']; ?>" class="repo-link">
                            <?php echo htmlspecialchars($repo["title"]); ?>
                        </a>
                    <?php endforeach; ?>
                <?php else: ?>
                    <!-- File List -->
                    <a href="/" class="repo-link">← Back to Repositories</a>
                    <div class="nav-section">
                        <div class="nav-section-title">Documentation Files</div>
                        <ul class="nav-list" id="fileList">
                            <?php foreach ($currentFiles as $fileItem): ?>
                                <?php
                                $displayName = getDisplayName($fileItem);
                                $urlPath = getUrlPath($repos[$selectedRepo]['slug'], $fileItem);
                                $isActive = ($file === $fileItem) ? 'active' : '';
                                ?>
                                <li class="nav-item">
                                    <a href="/<?php echo $urlPath; ?>" 
                                       class="nav-link <?php echo $isActive; ?>" 
                                       onclick="loadFile('<?php echo addslashes($fileItem); ?>', event)">
                                        <?php echo htmlspecialchars($displayName); ?>
                                    </a>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </nav>

        <!-- Content Wrapper -->
        <div class="content-wrapper">
            <!-- Main Content -->
            <main class="main-content" id="mainContent">
                <?php if ($selectedRepo >= 0): ?>
                    <!-- File Content -->
                    <div class="markdown-content slide-in">
                        <?php echo $Parsedown->text($currentContent); ?>
                    </div>
                <?php else: ?>
                    <!-- Welcome Screen -->
                    <div class="welcome-screen slide-in">
                        <h1 class="welcome-title">Mappls API Documentation</h1>
                        <p class="welcome-subtitle">Explore comprehensive documentation for Mappls mapping APIs and SDKs</p>
                        <div class="repo-grid">
                            <?php foreach ($repos as $i => $repo): ?>
                                <a href="/<?php echo $repo['slug']; ?>" class="repo-card">
                                    <h3 class="repo-card-title"><?php echo htmlspecialchars($repo["title"]); ?></h3>
                                    <p class="repo-card-description"><?php echo htmlspecialchars($repo["description"]); ?></p>
                                </a>
                            <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            </main>

            <!-- Table of Contents -->
            <aside class="toc-sidebar" id="tocSidebar">
                <?php if ($selectedRepo >= 0): ?>
                    <div class="toc-wrapper">
                        <h6 class="toc-title">On This Page</h6>
                        <?php if (!empty($currentHeadings)): ?>
                            <ul class="toc-list">
                                <?php foreach ($currentHeadings as $heading): ?>
                                    <li class="toc-item level-<?php echo $heading['level']; ?>">
                                        <a href="#<?php echo $heading['id']; ?>" class="toc-link" onclick="scrollToHeading('<?php echo $heading['id']; ?>')">
                                            <?php echo htmlspecialchars($heading['text']); ?>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>
                        <?php endif; ?>
                    </div>
                <?php else: ?>
                    <div class="toc-wrapper">
                        <h6 class="toc-title">Quick Start</h6>
                        <ul class="toc-list">
                            <li class="toc-item"><a href="#" class="toc-link">Getting Started</a></li>
                            <li class="toc-item"><a href="#" class="toc-link">API Reference</a></li>
                            <li class="toc-item"><a href="#" class="toc-link">SDK Downloads</a></li>
                            <li class="toc-item"><a href="#" class="toc-link">Examples</a></li>
                        </ul>
                    </div>
                <?php endif; ?>
            </aside>
        </div>
    </div>

    <script>
        // Global variables populated by PHP
        let currentRepo = <?php echo $selectedRepo; ?>;
        let currentFile = '<?php echo addslashes($file); ?>';
        let allFiles = <?php echo json_encode($currentFiles); ?>;
        let repos = <?php echo json_encode($repos); ?>;
        let contentCache = {};

        // Dynamic file loading with AJAX
        async function loadFile(fileName, event) {
            if (event) {
                event.preventDefault();
            }
            
            if (currentRepo < 0) return;
            
            // Show loading state
            const mainContent = document.getElementById('mainContent');
            mainContent.innerHTML = `
                <div class="loading-content">
                    <div class="loading"></div>
                    <span>Loading content...</span>
                </div>`;
            
            try {
                const response = await fetch(`?repo=${currentRepo}&file=${encodeURIComponent(fileName)}&ajax=1&action=getContent`);
                const data = await response.json();
                
                // Update main content
                mainContent.innerHTML = `
                    <div class="markdown-content slide-in">
                        ${data.content}
                    </div>`;
                
                // Update TOC
                updateTOC(data.headings);
                
                // Update active file in sidebar
                updateActiveFile(fileName);
                
                // Update current file
                currentFile = fileName;
                
                // Update URL to new format
                const urlPath = getFileUrlPath(data.repo.slug, fileName);
                window.history.pushState(null, '', `/${urlPath}`);
                
            } catch (error) {
                console.error('Error loading file:', error);
                mainContent.innerHTML = `
                    <div class="markdown-content">
                        <h1>Error Loading Content</h1>
                        <p>Could not load the requested documentation file. Please try again.</p>
                    </div>`;
            }
        }

        // Get URL path for a file
        function getFileUrlPath(repoSlug, filePath) {
            const pathWithoutExt = filePath.replace(/\.md$/i, '');
            return repoSlug + '/' + pathWithoutExt;
        }

        // Get display name for a file
        function getDisplayName(filePath) {
            const fileName = filePath.split('/').pop();
            
            // If it's README.md, use the folder name
            if (fileName.toLowerCase() === 'readme.md') {
                const pathParts = filePath.split('/');
                if (pathParts.length > 1) {
                    const folderName = pathParts[pathParts.length - 2];
                    return folderName.split(/[-_]/).map(word => 
                        word.charAt(0).toUpperCase() + word.slice(1).toLowerCase()
                    ).join(' ');
                }
                return 'Getting Started';
            }
            
            // Remove .md extension and format name
            const name = fileName.replace(/\.md$/i, '');
            return name.split(/[-_]/).map(word => 
                word.charAt(0).toUpperCase() + word.slice(1).toLowerCase()
            ).join(' ');
        }

        // Update table of contents
        function updateTOC(headings) {
            const tocSidebar = document.getElementById('tocSidebar');
            
            let tocHTML = `
                <div class="toc-wrapper">
                    <h6 class="toc-title">On This Page</h6>`;
            
            if (headings && headings.length > 0) {
                tocHTML += '<ul class="toc-list">';
                headings.forEach(heading => {
                    tocHTML += `
                        <li class="toc-item level-${heading.level}">
                            <a href="#${heading.id}" class="toc-link" onclick="scrollToHeading('${heading.id}')">
                                ${heading.text}
                            </a>
                        </li>`;
                });
                tocHTML += '</ul>';
            } else {
                tocHTML += '<p style="padding: 16px; color: var(--text-muted); font-size: 14px;">No headings found</p>';
            }
            
            tocHTML += '</div>';
            tocSidebar.innerHTML = tocHTML;
        }

        // Update active file in sidebar
        function updateActiveFile(fileName) {
            const navLinks = document.querySelectorAll('.nav-link');
            navLinks.forEach(link => {
                link.classList.remove('active');
                const onclick = link.getAttribute('onclick');
                if (onclick && onclick.includes(`'${fileName}'`)) {
                    link.classList.add('active');
                }
            });
        }

        // Scroll to heading
        function scrollToHeading(id) {
            const element = document.getElementById(id);
            if (element) {
                element.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }

        // Search functionality
        async function performSearch() {
            const query = document.getElementById('globalSearch').value.trim();
            const resultsDiv = document.getElementById('searchResults');
            
            if (query.length < 2) {
                resultsDiv.style.display = 'none';
                return;
            }
            
            resultsDiv.innerHTML = '<div class="search-result">Searching...</div>';
            resultsDiv.style.display = 'block';
            
            let results = [];
            
            // Search repositories
            repos.forEach((repo, index) => {
                const repoName = repo.name;
                const repoTitle = repo.title;
                const description = repo.description;
                
                if (repoName.toLowerCase().includes(query.toLowerCase()) ||
                    repoTitle.toLowerCase().includes(query.toLowerCase()) ||
                    description.toLowerCase().includes(query.toLowerCase())) {
                    results.push({
                        title: repoTitle,
                        path: 'Repository',
                        url: `/${repo.slug}`,
                        score: 10
                    });
                }
            });
            
            // Search current repo files if a repo is selected
            if (currentRepo >= 0) {
                allFiles.forEach(file => {
                    const displayName = getDisplayName(file);
                    const filePath = file;
                    
                    if (displayName.toLowerCase().includes(query.toLowerCase()) || 
                        filePath.toLowerCase().includes(query.toLowerCase())) {
                        const urlPath = getFileUrlPath(repos[currentRepo].slug, file);
                        results.push({
                            title: displayName,
                            path: filePath,
                            url: `/${urlPath}`,
                            score: displayName.toLowerCase() === query.toLowerCase() ? 9 : 7,
                            action: () => loadFile(file)
                        });
                    }
                });
                
                // Search current page content if viewing a file
                const currentContent = document.querySelector('.markdown-content');
                if (currentContent) {
                    const textContent = currentContent.textContent.toLowerCase();
                    const queryLower = query.toLowerCase();
                    
                    if (textContent.includes(queryLower)) {
                        const sentences = textContent.split('.').filter(s => s.includes(queryLower));
                        sentences.slice(0, 3).forEach((sentence, i) => {
                            const snippet = sentence.trim().substring(0, 100) + '...';
                            results.push({
                                title: `Current page result ${i + 1}`,
                                path: getDisplayName(currentFile),
                                url: '#',
                                snippet: snippet,
                                score: 8,
                                action: () => {
                                    resultsDiv.style.display = 'none';
                                    window.scrollTo(0, 0);
                                }
                            });
                        });
                    }
                }
            }
            
            // Sort results by score
            results.sort((a, b) => b.score - a.score);
            
            displaySearchResults(results.slice(0, 10));
        }

        // Display search results
        function displaySearchResults(results) {
            const resultsDiv = document.getElementById('searchResults');
            
            if (results.length === 0) {
                resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
            } else {
                resultsDiv.innerHTML = results.map((result, index) => `
                    <div class="search-result" onclick="executeSearchAction(${index})">
                        <div class="search-result-title">${result.title}</div>
                        <div class="search-result-path">${result.path}</div>
                        ${result.snippet ? `<div class="search-result-snippet">${result.snippet}</div>` : ''}
                    </div>
                `).join('');
                
                // Store results for action execution
                window.currentSearchResults = results;
            }
            
            resultsDiv.style.display = 'block';
        }

        // Execute search result action
        function executeSearchAction(index) {
            const result = window.currentSearchResults[index];
            if (result) {
                if (result.action) {
                    result.action();
                } else if (result.url && result.url !== '#') {
                    window.location.href = result.url;
                }
                document.getElementById('searchResults').style.display = 'none';
                document.getElementById('globalSearch').value = '';
            }
        }

        // Filter files in sidebar
        function filterFiles() {
            const query = document.getElementById('folderSearch').value.toLowerCase();
            const fileItems = document.querySelectorAll('#fileList .nav-item');
            
            fileItems.forEach(item => {
                const fileName = item.textContent.toLowerCase();
                if (fileName.includes(query)) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        }

        // Event listeners
        document.addEventListener('DOMContentLoaded', function() {
            // Smooth scroll for TOC links
            document.addEventListener('click', function(e) {
                if (e.target.classList.contains('toc-link')) {
                    e.preventDefault();
                    const target = document.querySelector(e.target.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }
                }
            });
        });

        // Close search results when clicking outside
        document.addEventListener('click', function(e) {
            const searchContainer = document.querySelector('.search-container');
            const resultsDiv = document.getElementById('searchResults');
            
            if (!searchContainer.contains(e.target)) {
                resultsDiv.style.display = 'none';
            }
        });

        // Handle search on Enter key
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Enter' && document.activeElement.id === 'globalSearch') {
                const results = document.querySelectorAll('.search-result');
                if (results.length > 0) {
                    results[0].click();
                }
            }
        });

        // Handle browser back/forward buttons
        window.addEventListener('popstate', function(e) {
            location.reload();
        });
    </script>
</body>
</html>