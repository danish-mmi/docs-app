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

function renderSimpleFileList($files, $repoIndex) {
    $html = '';
    
    foreach ($files as $file) {
        $displayName = basename($file);
        $isActive = (isset($_GET['file']) && $_GET['file'] === $file) ? 'active' : '';
        
        $html .= '<li class="nav-item ' . $isActive . '">';
        $html .= '<a href="?repo=' . $repoIndex . '&file=' . urlencode($file) . '" class="nav-link">';
        $html .= htmlspecialchars($displayName);
        $html .= '</a></li>';
    }
    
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
    
    $html = '<div class="toc-wrapper">';
    $html .= '<h6 class="toc-title">ON THIS PAGE</h6>';
    $html .= '<ul class="toc-list">';
    
    foreach ($headings as $heading) {
        $html .= '<li class="toc-item level-' . $heading['level'] . '">';
        $html .= '<a href="#' . $heading['id'] . '" class="toc-link">' . htmlspecialchars($heading['text']) . '</a>';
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
    <title><?php echo $selectedRepo >= 0 ? $repos[$selectedRepo]["name"] : "Mappls API Documentation"; ?></title>
    <link rel="stylesheet" href="style.css">
</head>
<body>

<header class="header">
    <div class="header-content">
        <a href="?" class="logo">
          <img src="https://developer.mappls.com/img/mappls-logo.svg" alt="Mappls api" class="themedImage_W2Cr themedImage--light_TfLj" height="32" width="121">
        </a>
        
        <div class="nav-tabs">
            <a href="" class="nav-tab">Home</a>
            <a href="?repo=3" class="nav-tab">Mapping</a>
            <a href="" class="nav-tab">Analytics</a>
            <a href="" class="nav-tab">Telematics</a>
            <a href="" class="nav-tab">Mappls Apps</a>
            <a href="" class="nav-tab">All Products</a>

            <?php #foreach ($repos as $i => $repo): ?>
                <!-- <a href="?repo=<?php #echo $i; ?>" class="nav-tab <?php #echo ($selectedRepo === $i) ? 'active' : ''; ?>">
                    <?php #echo str_replace('mappls-', '', $repo["name"]); ?>
                </a> -->
            <?php #endforeach; ?>
            <a href="https://auth.mappls.com/console" target="_blank" rel="noopener noreferrer" class="navbar__item navbar__link">Login<svg width="13.5" height="13.5" aria-hidden="true" viewBox="0 0 24 24" class="iconExternalLink_I5OW"><path fill="currentColor" d="M21 13v10h-21v-19h12v2h-10v15h17v-8h2zm3-12h-10.988l4.035 4-6.977 7.07 2.828 2.828 6.977-7.07 4.125 4.172v-11z"></path></svg></a>
            <a href="https://auth.mappls.com/console?process=signup" styele="    border: 1px solid #f18f4a;
    border-radius: 35px;
    color: #f18f4a;
    margin-right: 0;
    padding: 6px 25px;" target="_blank" rel="noopener noreferrer" class="navbar__item navbar__link">Signup <svg width="13.5" height="13.5" aria-hidden="true" viewBox="0 0 24 24" class="iconExternalLink_I5OW"><path fill="currentColor" d="M21 13v10h-21v-19h12v2h-10v15h17v-8h2zm3-12h-10.988l4.035 4-6.977 7.07 2.828 2.828 6.977-7.07 4.125 4.172v-11z"></path></svg></a>
        </div>
        
        <div class="search-wrapper">
            <span class="search-icon">🔍</span>
            <input type="text" class="search-input" id="globalSearch" placeholder="Search documentation..." onkeyup="performSearch()" />
            <div id="searchResults" class="search-results"></div>
        </div>
    </div>
</header>

<div class="main-layout">
    <nav class="sidebar">
        <div class="sidebar-section">
            <div class="section-header">
                Repositories
                <?php if ($selectedRepo >= 0): ?>
                    <input type="text" class="filter-input" id="folderSearch" placeholder="Filter..." onkeyup="filterFiles()" />
                <?php endif; ?>
            </div>
            
            <?php if ($selectedRepo < 0): ?>
                <?php foreach ($repos as $i => $repo): ?>
                    <a href="?repo=<?php echo $i; ?>" class="repo-link">
                        <?php echo htmlspecialchars($repo["name"]); ?>
                    </a>
                <?php endforeach; ?>
            <?php else: ?>
                <a href="?" class="repo-link">← Back to Repositories</a>
                <div class="section-header"><?php echo htmlspecialchars($repos[$selectedRepo]["name"]); ?></div>
                <ul class="nav-list" id="fileList">
                    <?php 
                    $files = fetchRepoFileTree($repos[$selectedRepo]["owner"], $repos[$selectedRepo]["name"], $repos[$selectedRepo]["branch"]);
                    echo renderSimpleFileList($files, $selectedRepo);
                    ?>
                </ul>
            <?php endif; ?>
        </div>
    </nav>

    <div class="content-wrapper">
        <main class="main-content">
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
                echo '<h1>Mappls API Documentation</h1>';
                echo '<p>Explore comprehensive documentation for Mappls mapping APIs and SDKs</p>';
                echo '<div class="repo-grid">';
                
                $repoDescriptions = [
                    "mappls-android-sdk" => "Android SDK for native mobile app development with mapping features",
                    "mappls-ios-sdk" => "iOS SDK for native iPhone and iPad applications",
                    "mappls-web-map-js" => "JavaScript SDK for web-based interactive maps",
                    "mappls-web-plugins" => "Additional plugins and widgets for web integration",
                    "mappls-rest-apis" => "REST API documentation for server-side integration",
                    "mappls-app-widgets" => "Ready-to-use widgets for various applications"
                ];
                
                foreach ($repos as $i => $repo) {
                    echo '<a href="?repo=' . $i . '" class="repo-card">';
                    echo '<h3>' . htmlspecialchars($repo["name"]) . '</h3>';
                    echo '<p>' . $repoDescriptions[$repo["name"]] . '</p>';
                    echo '</a>';
                }
                echo '</div></div>';
            }
            ?>
        </main>

        <aside class="toc-sidebar">
            <?php
            if ($selectedRepo >= 0) {
                $repo = $repos[$selectedRepo];
                $mdContent = fetchMarkdownFromGitHub($repo["owner"], $repo["name"], $repo["branch"], $file);
                $headings = extractHeadings($mdContent);
                echo renderTableOfContents($headings);
            } else {
                echo '<div class="toc-wrapper">';
                echo '<h6 class="toc-title">Quick Start</h6>';
                echo '<ul class="toc-list">';
                echo '<li class="toc-item"><a href="#" class="toc-link">Getting Started</a></li>';
                echo '<li class="toc-item"><a href="#" class="toc-link">API Reference</a></li>';
                echo '<li class="toc-item"><a href="#" class="toc-link">SDK Downloads</a></li>';
                echo '<li class="toc-item"><a href="#" class="toc-link">Examples</a></li>';
                echo '</ul></div>';
            }
            ?>
        </aside>
    </div>
</div>

<script>
let allFiles = <?php echo json_encode($selectedRepo >= 0 ? fetchRepoFileTree($repos[$selectedRepo]["owner"], $repos[$selectedRepo]["name"], $repos[$selectedRepo]["branch"]) : []); ?>;
let currentRepo = <?php echo $selectedRepo; ?>;
let repos = <?php echo json_encode($repos); ?>;
let contentCache = {};

// Function to fetch and cache markdown content for search
async function fetchMarkdownContent(repoIndex, filePath) {
    const cacheKey = `${repoIndex}-${filePath}`;
    if (contentCache[cacheKey]) {
        return contentCache[cacheKey];
    }
    
    try {
        const response = await fetch(`?repo=${repoIndex}&file=${encodeURIComponent(filePath)}&ajax=1`);
        if (response.ok) {
            const content = await response.text();
            contentCache[cacheKey] = content;
            return content;
        }
    } catch (error) {
        console.error('Error fetching content:', error);
    }
    
    return '';
}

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
        if (repoName.toLowerCase().includes(query.toLowerCase())) {
            results.push({
                title: repoName.replace('mappls-', ''),
                path: 'Repository',
                url: `?repo=${index}`,
                score: 10
            });
        }
    });
    
    // Search current repo files if a repo is selected
    if (currentRepo >= 0) {
        // Search file names
        allFiles.forEach(file => {
            const fileName = file.split('/').pop();
            const filePath = file;
            
            if (fileName.toLowerCase().includes(query.toLowerCase()) || 
                filePath.toLowerCase().includes(query.toLowerCase())) {
                results.push({
                    title: fileName,
                    path: filePath,
                    url: `?repo=${currentRepo}&file=${encodeURIComponent(file)}`,
                    score: fileName.toLowerCase() === query.toLowerCase() ? 9 : 7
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
                    const snippet = sentence.substring(0, 100) + '...';
                    results.push({
                        title: `Current page result ${i + 1}`,
                        path: `<?php echo isset($_GET['file']) ? $_GET['file'] : 'README.md'; ?>`,
                        url: `#`,
                        snippet: snippet,
                        score: 8
                    });
                });
            }
        }
    } else {
        // Search all repos when no specific repo is selected
        for (let repoIndex = 0; repoIndex < repos.length; repoIndex++) {
            const repo = repos[repoIndex];
            
            // This would require server-side search in a real implementation
            // For now, we'll just search repo names and suggest browsing
            if (repo.name.toLowerCase().includes(query.toLowerCase())) {
                results.push({
                    title: `Browse ${repo.name.replace('mappls-', '')} documentation`,
                    path: `Repository: ${repo.name}`,
                    url: `?repo=${repoIndex}`,
                    score: 6
                });
            }
        }
    }
    
    // Sort results by score
    results.sort((a, b) => b.score - a.score);
    
    displaySearchResults(results.slice(0, 10));
}

function displaySearchResults(results) {
    const resultsDiv = document.getElementById('searchResults');
    
    if (results.length === 0) {
        resultsDiv.innerHTML = '<div class="search-result">No results found</div>';
    } else {
        resultsDiv.innerHTML = results.map(result => `
            <div class="search-result" onclick="navigateToResult('${result.url}')">
                <div class="search-result-title">${result.title}</div>
                <div class="search-result-path">${result.path}</div>
                ${result.snippet ? `<div class="search-result-snippet">${result.snippet}</div>` : ''}
            </div>
        `).join('');
    }
    
    resultsDiv.style.display = 'block';
}

function navigateToResult(url) {
    if (url === '#') {
        // Scroll to current page, close search
        document.getElementById('searchResults').style.display = 'none';
        window.scrollTo(0, 0);
    } else {
        window.location.href = url;
    }
}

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

// Close search results when clicking outside
document.addEventListener('click', function(e) {
    const searchWrapper = document.querySelector('.search-wrapper');
    const resultsDiv = document.getElementById('searchResults');
    
    if (!searchWrapper.contains(e.target)) {
        resultsDiv.style.display = 'none';
    }
});

// Smooth scroll for TOC links
document.querySelectorAll('.toc-link').forEach(link => {
    link.addEventListener('click', function(e) {
        e.preventDefault();
        const target = document.querySelector(this.getAttribute('href'));
        if (target) {
            target.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    });
});

// Enhanced search on Enter key
document.getElementById('globalSearch').addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        const results = document.querySelectorAll('.search-result');
        if (results.length > 0) {
            results[0].click();
        }
    }
});
</script>

</body>
</html>