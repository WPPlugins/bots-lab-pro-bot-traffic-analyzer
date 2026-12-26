<?php
defined( 'ABSPATH' ) || exit;

/**
 * Known bot signatures.
 *
 * Each entry: [ regex fragment (case-insensitive), display name, category, verify-domains|null ]
 * Order matters: first match wins, so specific signatures go first.
 *
 * Categories:
 *  search   – search engine crawlers (verifiable by forward-confirmed reverse DNS)
 *  ads      – advertising crawlers (Google AdsBot / AdSense)
 *  ai       – AI / LLM crawlers and agents
 *  seo      – SEO tool crawlers
 *  social   – link preview bots
 *  monitor  – uptime / performance monitors / site management
 *  feed     – RSS readers
 *  archiver – web archives
 *  tool     – HTTP libraries, headless browsers, automation
 *  scanner  – vulnerability scanners / internet-wide scanners
 *  bot      – generic or unidentified bot
 */
class WPBL_Bot_Signatures {

	const GOOGLE = array( 'googlebot.com', 'google.com', 'googleusercontent.com' ); // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- DNS host names used to verify crawlers; nothing is loaded from them.

	public static function categories() {
		return array(
			'human'    => array( 'label' => __( 'Humano', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#00b894', 'good' => true ),
			'search'   => array( 'label' => __( 'Buscador', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#257de0', 'good' => true ),
			'ads'      => array( 'label' => __( 'Publicidad', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#8a94a6', 'good' => true ),
			'social'   => array( 'label' => __( 'Redes sociales', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#ee7fac', 'good' => true ),
			'monitor'  => array( 'label' => __( 'Monitorización', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#008a17', 'good' => true ),
			'feed'     => array( 'label' => __( 'Lectores RSS', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#8a94a6', 'good' => true ),
			'ai'       => array( 'label' => __( 'IA / LLM', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#6a4ce2', 'good' => null ),
			'seo'      => array( 'label' => __( 'Herramientas SEO', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#f2a600', 'good' => null ),
			'archiver' => array( 'label' => __( 'Archivadores', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#8a94a6', 'good' => null ),
			'tool'     => array( 'label' => __( 'Scripts / librerías', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#f47230', 'good' => false ),
			'bot'      => array( 'label' => __( 'Bot desconocido', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#8a94a6', 'good' => false ),
			'scanner'  => array( 'label' => __( 'Escáner / ataque', 'bots-lab-pro-bot-traffic-analyzer' ), 'color' => '#ec4647', 'good' => false ),
		);
	}

	public static function all() {
		$g = self::GOOGLE;
		// Crawlers (Googlebot, AdsBot, special-case crawlers) always resolve to googlebot.com / google.com.
		// googleusercontent.com is only for user-triggered fetchers: it is also the PTR of any Google Cloud
		// VM, so accepting it for Googlebot would let a rented VM pass as the real one.
		$c = array( 'googlebot.com', 'google.com' );
		return array(
			// ---- Google family (verifiable) ----
			array( 'adsbot-google', 'Google AdsBot', 'ads', $c ),
			array( 'mediapartners-google', 'Google AdSense', 'ads', $c ),
			array( 'google-inspectiontool', 'Google Inspection Tool', 'search', $c ),
			array( 'googleother', 'GoogleOther', 'search', $c ),
			array( 'storebot-google', 'Google StoreBot', 'search', $c ),
			array( 'google-safety', 'Google Safety', 'search', $c ),
			array( 'feedfetcher-google', 'Google Feedfetcher', 'feed', $g ),
			array( 'apis-google', 'APIs-Google', 'search', $c ),
			array( 'google-read-aloud', 'Google Read Aloud', 'search', $g ),
			array( 'google-cloudvertexbot', 'Google CloudVertexBot', 'ai', $c ),
			array( 'googlebot-image', 'Googlebot Image', 'search', $c ),
			array( 'googlebot-video', 'Googlebot Video', 'search', $c ),
			array( 'googlebot-news', 'Googlebot News', 'search', $c ),
			array( 'googlebot', 'Googlebot', 'search', $c ),
			// ---- Other search engines ----
			array( 'bingpreview', 'Bing Preview', 'search', array( 'search.msn.com' ) ),
			array( 'adidxbot', 'Bing AdIdxBot', 'ads', array( 'search.msn.com' ) ),
			array( 'bingbot', 'Bingbot', 'search', array( 'search.msn.com' ) ),
			array( 'msnbot', 'MSNBot', 'search', array( 'search.msn.com' ) ),
			array( 'yandex(?:bot|images|video|mobilebot|news|metrika|direct|accessibilitybot|renderresourcesbot|search)', 'YandexBot', 'search', array( 'yandex.ru', 'yandex.net', 'yandex.com' ) ),
			array( 'baiduspider', 'Baiduspider', 'search', array( 'baidu.com', 'baidu.jp' ) ),
			array( 'applebot-extended', 'Applebot (AI)', 'ai', array( 'applebot.apple.com' ) ),
			array( 'applebot', 'Applebot', 'search', array( 'applebot.apple.com' ) ),
			array( 'duckassistbot', 'DuckAssistBot', 'ai', null ),
			array( 'duckduckbot|duckduckgo-favicons-bot', 'DuckDuckBot', 'search', null ),
			array( 'yahoo! slurp|slurp', 'Yahoo Slurp', 'search', array( 'crawl.yahoo.net', 'yahoo.net' ) ),
			array( 'seznambot', 'SeznamBot', 'search', array( 'seznam.cz' ) ),
			array( 'yeti\/', 'Naver Yeti', 'search', array( 'naver.com' ) ),
			array( 'sogou', 'Sogou Spider', 'search', array( 'sogou.com' ) ),
			array( 'petalbot', 'PetalBot', 'search', array( 'petalsearch.com', 'aspiegel.com' ) ),
			array( 'qwantbot|qwant-news', 'Qwantbot', 'search', array( 'qwant.com' ) ),
			array( 'mojeekbot', 'MojeekBot', 'search', array( 'mojeek.com' ) ),
			array( 'coccocbot', 'CocCocBot', 'search', array( 'coccoc.com' ) ),
			array( 'exabot', 'Exabot', 'search', null ),
			// ---- AI / LLM ----
			array( 'gptbot', 'GPTBot (OpenAI)', 'ai', null ),
			array( 'chatgpt-user', 'ChatGPT-User', 'ai', null ),
			array( 'oai-searchbot', 'OAI-SearchBot', 'ai', null ),
			array( 'claudebot|claude-web|claude-user|claude-searchbot|anthropic-ai', 'ClaudeBot (Anthropic)', 'ai', null ),
			array( 'perplexitybot|perplexity-user', 'PerplexityBot', 'ai', null ),
			array( 'ccbot', 'CCBot (Common Crawl)', 'ai', null ),
			array( 'bytespider', 'Bytespider (ByteDance)', 'ai', null ),
			array( 'amazonbot', 'Amazonbot', 'ai', array( 'crawl.amazonbot.amazon' ) ),
			array( 'meta-externalagent|meta-externalfetcher|facebookbot', 'Meta AI crawler', 'ai', null ),
			array( 'cohere-ai|cohere-training', 'Cohere', 'ai', null ),
			array( 'diffbot', 'Diffbot', 'ai', null ),
			array( 'youbot', 'YouBot', 'ai', null ),
			array( 'mistralai-user', 'MistralAI', 'ai', null ),
			array( 'timpibot', 'Timpibot', 'ai', null ),
			array( 'imagesiftbot', 'ImagesiftBot', 'ai', null ),
			array( 'omgilibot|omgili', 'Omgilibot', 'ai', null ),
			array( 'ai2bot', 'AI2Bot', 'ai', null ),
			array( 'pangubot', 'PanguBot', 'ai', null ),
			array( 'kangaroo bot', 'Kangaroo Bot', 'ai', null ),
			array( 'iaskspider', 'iAskSpider', 'ai', null ),
			array( 'velenpublicwebcrawler', 'Velen crawler', 'ai', null ),
			// ---- SEO tools ----
			array( 'ahrefs(?:bot|siteaudit)', 'AhrefsBot', 'seo', array( 'ahrefs.com', 'ahrefs.net' ) ),
			array( 'semrushbot|siteauditbot|semrush', 'SemrushBot', 'seo', null ),
			array( 'mj12bot', 'Majestic MJ12', 'seo', null ),
			array( 'dotbot', 'Moz DotBot', 'seo', null ),
			array( 'rogerbot', 'Moz Rogerbot', 'seo', null ),
			array( 'blexbot', 'BLEXBot', 'seo', null ),
			array( 'dataforseobot', 'DataForSeoBot', 'seo', null ),
			array( 'serpstatbot', 'SerpstatBot', 'seo', null ),
			array( 'seokicks', 'SEOkicks', 'seo', null ),
			array( 'screaming frog', 'Screaming Frog', 'seo', null ),
			array( 'sitebulb', 'Sitebulb', 'seo', null ),
			array( 'barkrowler', 'Barkrowler', 'seo', null ),
			array( 'seekport', 'Seekport', 'seo', null ),
			array( 'linkdexbot', 'Linkdex', 'seo', null ),
			array( 'megaindex', 'MegaIndex', 'seo', null ),
			array( 'deepcrawl|lumar', 'Lumar', 'seo', null ),
			array( 'oncrawl', 'OnCrawl', 'seo', null ),
			array( 'seobilitybot', 'Seobility', 'seo', null ),
			array( 'awario', 'Awario', 'seo', null ),
			array( 'linkpadbot', 'LinkpadBot', 'seo', null ),
			array( 'zoominfobot', 'ZoominfoBot', 'seo', null ),
			// ---- Social previews ----
			array( 'facebookexternalhit|facebookcatalog', 'Facebook preview', 'social', null ),
			array( 'twitterbot', 'Twitter/X', 'social', null ),
			array( 'linkedinbot', 'LinkedIn', 'social', null ),
			array( 'pinterestbot|pinterest/0\\.', 'Pinterest', 'social', null ),
			array( 'slackbot|slack-imgproxy', 'Slack', 'social', null ),
			array( 'discordbot', 'Discord', 'social', null ),
			array( 'telegrambot', 'Telegram', 'social', null ),
			array( 'whatsapp', 'WhatsApp', 'social', null ),
			array( 'skypeuripreview', 'Skype', 'social', null ),
			array( 'redditbot', 'Reddit', 'social', null ),
			array( 'embedly', 'Embedly', 'social', null ),
			array( 'iframely', 'Iframely', 'social', null ),
			array( 'vkshare', 'VK', 'social', null ),
			array( 'mastodon', 'Mastodon', 'social', null ),
			array( 'cardyb', 'Bluesky', 'social', null ),
			// ---- Monitoring / management ----
			array( 'uptimerobot', 'UptimeRobot', 'monitor', null ),
			array( 'pingdom', 'Pingdom', 'monitor', null ),
			array( 'statuscake', 'StatusCake', 'monitor', null ),
			array( 'site24x7', 'Site24x7', 'monitor', null ),
			array( 'betteruptime|better stack|betterstack', 'Better Stack', 'monitor', null ),
			array( 'uptime-kuma', 'Uptime Kuma', 'monitor', null ),
			array( 'datadog', 'Datadog', 'monitor', null ),
			array( 'newrelicpinger', 'New Relic', 'monitor', null ),
			array( 'gtmetrix', 'GTmetrix', 'monitor', null ),
			array( 'chrome-lighthouse|pagespeed', 'Google Lighthouse', 'monitor', null ),
			array( 'freshping', 'Freshping', 'monitor', null ),
			array( 'hetrixtools', 'HetrixTools', 'monitor', null ),
			array( 'jetpack|wordpress\.com', 'Jetpack / WordPress.com', 'monitor', null ),
			array( 'managewp', 'ManageWP', 'monitor', null ),
			array( 'mainwp', 'MainWP', 'monitor', null ),
			array( 'wp rocket', 'WP Rocket', 'monitor', null ),
			array( 'cloudflare-alwaysonline|cloudflare-healthchecks', 'Cloudflare', 'monitor', null ),
			array( 'uptime\.com|uptimebot', 'Uptime bot', 'monitor', null ),
			array( 'wordpress\/[0-9]', 'WordPress (loopback)', 'monitor', null ),
			// ---- Feeds ----
			array( 'feedly', 'Feedly', 'feed', null ),
			array( 'feedbin', 'Feedbin', 'feed', null ),
			array( 'inoreader', 'Inoreader', 'feed', null ),
			array( 'newsblur', 'NewsBlur', 'feed', null ),
			array( 'theoldreader', 'The Old Reader', 'feed', null ),
			array( 'tiny tiny rss', 'Tiny Tiny RSS', 'feed', null ),
			array( 'feedspot', 'Feedspot', 'feed', null ),
			array( 'netnewswire', 'NetNewsWire', 'feed', null ),
			array( 'superfeedr', 'Superfeedr', 'feed', null ),
			array( 'feedburner', 'FeedBurner', 'feed', null ),
			// ---- Archivers ----
			array( 'ia_archiver|archive\.org_bot|wayback', 'Internet Archive', 'archiver', null ),
			array( 'heritrix', 'Heritrix', 'archiver', null ),
			// ---- Vulnerability / internet scanners ----
			array( 'sqlmap', 'sqlmap', 'scanner', null ),
			array( 'nikto', 'Nikto', 'scanner', null ),
			array( 'nmap', 'Nmap', 'scanner', null ),
			array( 'masscan', 'Masscan', 'scanner', null ),
			array( 'zgrab', 'ZGrab', 'scanner', null ),
			array( 'nuclei', 'Nuclei', 'scanner', null ),
			array( 'wpscan', 'WPScan', 'scanner', null ),
			array( 'acunetix', 'Acunetix', 'scanner', null ),
			array( 'nessus', 'Nessus', 'scanner', null ),
			array( 'openvas', 'OpenVAS', 'scanner', null ),
			array( 'arachni', 'Arachni', 'scanner', null ),
			array( 'w3af', 'w3af', 'scanner', null ),
			array( 'dirbuster|gobuster|feroxbuster|dirsearch', 'Dir brute-forcer', 'scanner', null ),
			array( 'ffuf|wfuzz', 'Fuzzer', 'scanner', null ),
			array( 'burp', 'Burp Suite', 'scanner', null ),
			array( 'zmeu|morfeus|jorgee', 'Exploit kit', 'scanner', null ),
			array( 'censysinspect|censys', 'Censys', 'scanner', null ),
			array( 'expanse', 'Palo Alto Expanse', 'scanner', null ),
			array( 'internetmeasurement|internet-measurement', 'InternetMeasurement', 'scanner', null ),
			array( 'l9explore|l9tcpid|leakix', 'LeakIX', 'scanner', null ),
			array( 'netcraft', 'Netcraft', 'scanner', null ),
			array( 'odin\.io|odin-scan', 'Odin scanner', 'scanner', null ),
			array( 'mozlila|mozila\/|mozilla\/4\.0 \(compatible; msie 6\.0; windows nt 5\.1\)$', 'Fake browser UA', 'scanner', null ),
			array( 'xfa1|hello,? world', 'Malicious probe', 'scanner', null ),
			array( 'fasthttp', 'fasthttp', 'scanner', null ),
			// ---- Tools / libraries / automation ----
			array( 'headlesschrome', 'Headless Chrome', 'tool', null ),
			array( 'phantomjs', 'PhantomJS', 'tool', null ),
			array( 'puppeteer', 'Puppeteer', 'tool', null ),
			array( 'playwright', 'Playwright', 'tool', null ),
			array( 'selenium|webdriver', 'Selenium', 'tool', null ),
			array( 'scrapy', 'Scrapy', 'tool', null ),
			array( 'python-requests', 'python-requests', 'tool', null ),
			array( 'python-urllib|python\/', 'Python urllib', 'tool', null ),
			array( 'aiohttp', 'aiohttp', 'tool', null ),
			array( 'httpx', 'httpx', 'tool', null ),
			array( 'go-http-client', 'Go http client', 'tool', null ),
			array( 'okhttp', 'OkHttp', 'tool', null ),
			array( 'apache-httpclient', 'Apache HttpClient', 'tool', null ),
			array( 'java\/[0-9]', 'Java', 'tool', null ),
			array( 'libwww-perl|lwp::simple', 'libwww-perl', 'tool', null ),
			array( 'guzzlehttp', 'Guzzle (PHP)', 'tool', null ),
			array( '^php\/|php-curl', 'PHP client', 'tool', null ),
			array( 'axios', 'axios', 'tool', null ),
			array( 'node-fetch|undici|node\.js', 'Node.js client', 'tool', null ),
			array( '^ruby', 'Ruby client', 'tool', null ),
			array( '^curl\/|libcurl', 'curl', 'tool', null ),
			array( '^wget', 'Wget', 'tool', null ),
			array( 'httrack', 'HTTrack', 'tool', null ),
			array( 'postmanruntime', 'Postman', 'tool', null ),
			array( 'insomnia', 'Insomnia', 'tool', null ),
			array( 'httpie', 'HTTPie', 'tool', null ),
			array( 'colly', 'Colly', 'tool', null ),
			array( 'nutch', 'Apache Nutch', 'tool', null ),
			array( 'winhttp', 'WinHTTP', 'tool', null ),
			array( 'reqwest', 'reqwest (Rust)', 'tool', null ),
			array( 'dart:io|dart\/', 'Dart client', 'tool', null ),
			array( 'cpp-httplib|wininet', 'HTTP library', 'tool', null ),
		);
	}

	/**
	 * Generic bot patterns (last resort).
	 */
	public static function generic_pattern() {
		return '~(bot\b|bot[\/;_\-]|crawl|spider|slurp|scrap|fetcher|archiver|scanner|checker|monitor|preview|validator|^[a-z0-9\-_]+\/[0-9.]+$)~i';
	}

	/**
	 * Request paths typical of exploitation attempts (WordPress & generic).
	 * They are matched against the decoded path, case-insensitive.
	 */
	public static function exploit_path_pattern() {
		return '~(?:'
			. '/\.(?:env|git|svn|hg|aws|ssh|docker|vscode|idea|ds_store|htpasswd|bash_history)(?:/|$|\.)'
			. '|wp-config\.(?:php[\.\~_\-].+|bak|old|save|swp|txt|orig|dist|zip)'
			. '|/(?:phpinfo|info|test|i)\.php$'
			. '|/(?:phpmyadmin|pma|myadmin|mysqladmin|dbadmin|adminer)(?:/|\.php|$)'
			. '|/vendor/phpunit|eval-stdin\.php'
			. '|/cgi-bin/'
			. '|/(?:shell|c99|r57|wso|alfa|b374k|indoxploit|up|uploader|cmd|x|bypass|marijuana|leaf)\.php'
			. '|/wp-content/uploads/.+\.(?:php\d?|phtml|phar)'
			. '|/wp-admin/(?:install|setup-config)\.php'
			. '|/wp-content/(?:debug\.log|backup-db|backups?)'
			. '|\.(?:sql|sqlite|bak|backup|old|tar|tgz|7z|rar)(?:\.gz)?$'
			. '|/(?:backup|backups|dump|db|database|site)\.(?:zip|tar|gz|sql)'
			. '|/etc/passwd|/proc/self|\.\./|%2e%2e'
			. '|/(?:boaform|hnap1|setup\.cgi|goform|actuator|solr/|_ignition|telescope|jenkins|manager/html|remote/login|owa/|autodiscover|druid/|console/login|geoserver|vpn/|sslvpn|dana-na|ecp/|aspnet_client)'
			. '|/server-status|/elmah\.axd|/web\.config|/\.well-known/.+\.php'
			. '|/xmlrpc\.php\?rsd=.*%'
			. '|/(?:filemanager|elfinder|kcfinder|fckeditor|ckfinder|timthumb|revslider_show_image)'
			. ')~i';
	}

	/**
	 * Attack payloads in path/query (SQLi, XSS, LFI/RFI, RCE, Log4Shell…).
	 */
	public static function attack_pattern() {
		return '~(?:'
			. 'union(?:\s|\+|/\*.*?\*/)+(?:all(?:\s|\+)+)?select'
			. '|select(?:\s|\+)+.{1,80}(?:\s|\+)+from(?:\s|\+)+(?:information_schema|mysql\.|wp_users|pg_)'
			. '|(?:sleep|benchmark|pg_sleep|waitfor(?:\s|\+)+delay)\s*\('
			. '|\bor\b(?:\s|\+)+[\'"]?\d+[\'"]?(?:\s|\+)*=(?:\s|\+)*[\'"]?\d+'
			. '|<\s*script|javascript:|on(?:error|load|mouseover)\s*=|<\s*svg[^>]*onload'
			. '|\$\{jndi:|\$\{\$\{'
			. '|base64_decode\s*\(|eval\s*\(|system\s*\(|passthru\s*\(|shell_exec\s*\(|assert\s*\('
			. '|(?:php|data|expect|zip|phar)://'
			. '|(?:;|\||`|\$\()(?:\s|\+)*(?:wget|curl|nc|bash|sh|chmod|python|perl)(?:\s|\+)'
			. '|/bin/(?:sh|bash)|cmd\.exe'
			. ')~i';
	}

	/**
	 * Hostname patterns of hosting providers / clouds (from rDNS).
	 * A "browser" coming from a datacenter is a strong bot signal.
	 */
	public static function datacenter_rdns_pattern() {
		return '~(?:amazonaws\.com|compute\.internal|googleusercontent\.com|bc\.googleusercontent|cloudapp\.net|azure|digitalocean|linode|akamaitechnologies|members\.linode|vultr|choopa|hetzner|your-server\.de|ovh\.(?:net|ca|us)|ip-\d+-\d+-\d+\.eu|contabo|scaleway|online\.net|leaseweb|hostinger|hostwinds|colocrossing|m247|datacamp|psychz|quadranet|oraclecloud|oraclevcn|alibaba|aliyun|tencent|kimsufi|servers\.com|dedibox|hosted-by|server|vps|dedicated|static\.\d+\.\d+)~i'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Pattern to recognise data-centre host names; nothing is loaded.
	}
}
