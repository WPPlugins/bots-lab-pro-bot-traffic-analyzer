<?php
/**
 * AI crawlers: who they are, which company runs them, what they use your content for, what they read,
 * what they cost your server, how much traffic the AI assistants send back and how it compares with the
 * previous period. Analysis only (the policy that allows, limits or blocks them lives in WPBL_AI_Policy,
 * the check against the official IP ranges in WPBL_AI_Verify).
 */
defined( 'ABSPATH' ) || exit;

// Table names come from $wpdb->prefix plus fixed suffixes (WPBL_Bot_DB::t(), jobs_t()) and fixed
// SQL fragments defined in this plugin; every user-supplied value goes through $wpdb->prepare().
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange

class WPBL_AI {

	/**
	 * Known AI crawlers. 'name' is the bot name given by the detector; 'tokens' are the robots.txt
	 * user-agents. Purposes: training (model training), search (AI search engines), assistant
	 * (fetches a page when a user asks), data (datasets / data resellers). 'ranges' are the official
	 * IP lists published by the company (used by WPBL_AI_Verify).
	 */
	public static function catalog() {
		return array(
			'gptbot'          => array( 'name' => 'GPTBot (OpenAI)', 'company' => 'OpenAI', 'purpose' => 'training', 'tokens' => array( 'GPTBot' ), 'ranges' => true ),
			'oai-searchbot'   => array( 'name' => 'OAI-SearchBot', 'company' => 'OpenAI', 'purpose' => 'search', 'tokens' => array( 'OAI-SearchBot' ), 'ranges' => true ),
			'chatgpt-user'    => array( 'name' => 'ChatGPT-User', 'company' => 'OpenAI', 'purpose' => 'assistant', 'tokens' => array( 'ChatGPT-User' ), 'ranges' => true ),
			'claudebot'       => array( 'name' => 'ClaudeBot (Anthropic)', 'company' => 'Anthropic', 'purpose' => 'training', 'tokens' => array( 'ClaudeBot', 'Claude-SearchBot', 'Claude-User', 'anthropic-ai' ), 'ranges' => true ),
			'google-extended' => array( 'name' => 'Google-Extended', 'company' => 'Google', 'purpose' => 'training', 'tokens' => array( 'Google-Extended' ), 'robots_only' => true ),
			'google-vertex'   => array( 'name' => 'Google CloudVertexBot', 'company' => 'Google', 'purpose' => 'assistant', 'tokens' => array( 'Google-CloudVertexBot' ), 'ranges' => true ),
			'gemini-research' => array( 'name' => 'Gemini Deep Research', 'company' => 'Google', 'purpose' => 'assistant', 'tokens' => array( 'Gemini-Deep-Research' ), 'ranges' => true ),
			'notebooklm'      => array( 'name' => 'Google NotebookLM', 'company' => 'Google', 'purpose' => 'assistant', 'tokens' => array( 'Google-NotebookLM' ), 'ranges' => true ),
			'perplexitybot'   => array( 'name' => 'PerplexityBot', 'company' => 'Perplexity', 'purpose' => 'search', 'tokens' => array( 'PerplexityBot', 'Perplexity-User' ), 'ranges' => true ),
			'meta'            => array( 'name' => 'Meta AI crawler', 'company' => 'Meta', 'purpose' => 'training', 'tokens' => array( 'meta-externalagent', 'meta-externalfetcher', 'FacebookBot' ) ),
			'meta-indexer'    => array( 'name' => 'Meta WebIndexer', 'company' => 'Meta', 'purpose' => 'search', 'tokens' => array( 'meta-webindexer' ) ),
			'applebot-ext'    => array( 'name' => 'Applebot (AI)', 'company' => 'Apple', 'purpose' => 'training', 'tokens' => array( 'Applebot-Extended' ), 'ranges' => true ),
			'amazonbot'       => array( 'name' => 'Amazonbot', 'company' => 'Amazon', 'purpose' => 'assistant', 'tokens' => array( 'Amazonbot' ) ),
			'amzn-search'     => array( 'name' => 'Amzn-SearchBot', 'company' => 'Amazon', 'purpose' => 'search', 'tokens' => array( 'Amzn-SearchBot' ) ),
			'amzn-user'       => array( 'name' => 'Amzn-User', 'company' => 'Amazon', 'purpose' => 'assistant', 'tokens' => array( 'Amzn-User' ) ),
			'bytespider'      => array( 'name' => 'Bytespider (ByteDance)', 'company' => 'ByteDance', 'purpose' => 'training', 'tokens' => array( 'Bytespider' ) ),
			'tiktokspider'    => array( 'name' => 'TikTokSpider (ByteDance)', 'company' => 'ByteDance', 'purpose' => 'training', 'tokens' => array( 'TikTokSpider' ) ),
			'deepseek'        => array( 'name' => 'DeepSeekBot', 'company' => 'DeepSeek', 'purpose' => 'training', 'tokens' => array( 'DeepSeekBot' ) ),
			'chatglm'         => array( 'name' => 'ChatGLM Spider', 'company' => 'Zhipu AI', 'purpose' => 'training', 'tokens' => array( 'ChatGLM-Spider' ) ),
			'ccbot'           => array( 'name' => 'CCBot (Common Crawl)', 'company' => 'Common Crawl', 'purpose' => 'data', 'tokens' => array( 'CCBot' ), 'ranges' => true ),
			'cohere'          => array( 'name' => 'Cohere', 'company' => 'Cohere', 'purpose' => 'training', 'tokens' => array( 'cohere-ai', 'cohere-training-data-crawler' ) ),
			'mistral'         => array( 'name' => 'MistralAI', 'company' => 'Mistral AI', 'purpose' => 'assistant', 'tokens' => array( 'MistralAI-User' ), 'ranges' => true ),
			'duckassist'      => array( 'name' => 'DuckAssistBot', 'company' => 'DuckDuckGo', 'purpose' => 'assistant', 'tokens' => array( 'DuckAssistBot' ), 'ranges' => true ),
			'youbot'          => array( 'name' => 'YouBot', 'company' => 'You.com', 'purpose' => 'search', 'tokens' => array( 'YouBot' ) ),
			'phindbot'        => array( 'name' => 'PhindBot', 'company' => 'Phind', 'purpose' => 'search', 'tokens' => array( 'PhindBot' ) ),
			'linerbot'        => array( 'name' => 'LinerBot', 'company' => 'Liner', 'purpose' => 'search', 'tokens' => array( 'LinerBot' ) ),
			'andibot'         => array( 'name' => 'AndiBot', 'company' => 'Andi', 'purpose' => 'search', 'tokens' => array( 'AndiBot' ) ),
			'iaskspider'      => array( 'name' => 'iAskSpider', 'company' => 'iAsk', 'purpose' => 'search', 'tokens' => array( 'iAskSpider' ) ),
			'wrtnbot'         => array( 'name' => 'WRTNBot', 'company' => 'Wrtn', 'purpose' => 'assistant', 'tokens' => array( 'WRTNBot' ) ),
			'quillbot'        => array( 'name' => 'QuillBot', 'company' => 'QuillBot', 'purpose' => 'assistant', 'tokens' => array( 'QuillBot' ) ),
			'diffbot'         => array( 'name' => 'Diffbot', 'company' => 'Diffbot', 'purpose' => 'data', 'tokens' => array( 'Diffbot' ) ),
			'ai2bot'          => array( 'name' => 'AI2Bot', 'company' => 'Allen Institute for AI', 'purpose' => 'training', 'tokens' => array( 'AI2Bot' ) ),
			'pangubot'        => array( 'name' => 'PanguBot', 'company' => 'Huawei', 'purpose' => 'training', 'tokens' => array( 'PanguBot' ) ),
			'kangaroo'        => array( 'name' => 'Kangaroo Bot', 'company' => 'Kangaroo LLM', 'purpose' => 'training', 'tokens' => array( 'Kangaroo Bot' ) ),
			'cotoyogi'        => array( 'name' => 'Cotoyogi', 'company' => 'ROIS', 'purpose' => 'training', 'tokens' => array( 'Cotoyogi' ) ),
			'icc'             => array( 'name' => 'ICC-Crawler', 'company' => 'NICT', 'purpose' => 'training', 'tokens' => array( 'ICC-Crawler' ) ),
			'webzio'          => array( 'name' => 'Webzio-Extended', 'company' => 'Webz.io', 'purpose' => 'training', 'tokens' => array( 'Webzio-Extended' ) ),
			'omgili'          => array( 'name' => 'Omgilibot', 'company' => 'Webz.io', 'purpose' => 'data', 'tokens' => array( 'omgili', 'omgilibot' ) ),
			'timpibot'        => array( 'name' => 'Timpibot', 'company' => 'Timpi', 'purpose' => 'data', 'tokens' => array( 'Timpibot' ) ),
			'imagesift'       => array( 'name' => 'ImagesiftBot', 'company' => 'ImageSift', 'purpose' => 'data', 'tokens' => array( 'ImagesiftBot' ) ),
			'img2dataset'     => array( 'name' => 'img2dataset', 'company' => 'LAION', 'purpose' => 'data', 'tokens' => array( 'img2dataset' ) ),
			'firecrawl'       => array( 'name' => 'FirecrawlAgent', 'company' => 'Firecrawl', 'purpose' => 'data', 'tokens' => array( 'FirecrawlAgent' ) ),
			'brightbot'       => array( 'name' => 'Brightbot (Bright Data)', 'company' => 'Bright Data', 'purpose' => 'data', 'tokens' => array( 'Brightbot' ) ),
			'novellum'        => array( 'name' => 'Novellum', 'company' => 'Novellum', 'purpose' => 'data', 'tokens' => array( 'Novellum' ) ),
			'sidetrade'       => array( 'name' => 'Sidetrade indexer', 'company' => 'Sidetrade', 'purpose' => 'data', 'tokens' => array( 'Sidetrade indexer bot' ) ),
			'qualified'       => array( 'name' => 'QualifiedBot', 'company' => 'Qualified', 'purpose' => 'data', 'tokens' => array( 'QualifiedBot' ) ),
			'velen'           => array( 'name' => 'Velen crawler', 'company' => 'Hunter', 'purpose' => 'data', 'tokens' => array( 'VelenPublicWebCrawler' ) ),
		);
	}

	/**
	 * AI assistants that send visitors back (the referer of a human visit). Company => referer hosts.
	 */
	public static function referrers() {
		return array(
			'OpenAI'     => array( 'chatgpt.com', 'chat.openai.com' ),
			'Perplexity' => array( 'perplexity.ai' ),
			'Anthropic'  => array( 'claude.ai' ),
			'Google'     => array( 'gemini.google.com', 'bard.google.com', 'notebooklm.google.com', 'aistudio.google.com' ),
			'Microsoft'  => array( 'copilot.microsoft.com', 'copilot.cloud.microsoft' ),
			'Meta'       => array( 'meta.ai' ),
			'You.com'    => array( 'you.com' ),
			'DeepSeek'   => array( 'chat.deepseek.com' ),
			'Mistral AI' => array( 'chat.mistral.ai' ),
			'xAI'        => array( 'grok.com', 'x.ai' ),
			'Phind'      => array( 'phind.com' ),
			'Andi'       => array( 'andisearch.com' ),
			'Liner'      => array( 'getliner.com' ),
		);
	}

	/** Company of an AI referer ('' when the referer is not an AI assistant). */
	public static function referrer_company( $referer ) {
		$host = strtolower( (string) wp_parse_url( (string) $referer, PHP_URL_HOST ) );
		if ( '' === $host ) {
			return '';
		}
		foreach ( self::referrers() as $company => $hosts ) {
			foreach ( $hosts as $h ) {
				if ( $host === $h || substr( $host, -strlen( '.' . $h ) ) === '.' . $h ) {
					return $company;
				}
			}
		}
		return '';
	}

	/** Catalog key of a detected bot name ('' when it is an AI crawler we do not list). */
	public static function key_for( $bot_name ) {
		static $map = null;
		if ( null === $map ) {
			$map = array();
			foreach ( self::catalog() as $k => $c ) {
				$map[ strtolower( $c['name'] ) ] = $k;
			}
		}
		return $map[ strtolower( (string) $bot_name ) ] ?? '';
	}

	/** What kind of content a URL is. */
	public static function content_type( $path ) {
		$p = strtolower( (string) $path );
		if ( '/' === $p || '' === $p ) {
			return 'home';
		}
		if ( preg_match( '~^/wp-content/uploads/|\.(jpe?g|png|gif|webp|avif|svg|pdf|mp4|mp3)$~', $p ) ) {
			return 'media';
		}
		if ( preg_match( '~^/(product|producto|productos|tienda|shop|store)(/|$)~', $p ) ) {
			return 'product';
		}
		if ( preg_match( '~/(category|categoria|categorias|tag|etiqueta|author|autor|product-category|categoria-producto)/|/page/\d+/?$~', $p ) ) {
			return 'archive';
		}
		if ( preg_match( '~/feed/?$|/rss|sitemap[^/]*\.xml|\.xml$~', $p ) ) {
			return 'feed';
		}
		if ( 0 === strpos( $p, '/wp-json/' ) ) {
			return 'api';
		}
		if ( preg_match( '~^/(robots\.txt|llms\.txt|llms-full\.txt|ads\.txt)$~', $p ) ) {
			return 'rules';
		}
		return 'content';
	}

	private static function span( $period ) {
		$map = array( '24h' => DAY_IN_SECONDS, '7d' => 7 * DAY_IN_SECONDS, '30d' => 30 * DAY_IN_SECONDS );
		return $map[ $period ] ?? 7 * DAY_IN_SECONDS;
	}

	/**
	 * Overview of a period, cached two minutes (the analysis reads tens of thousands of rows).
	 * Saving the settings, the "Refresh" button and any action that changes the data clear it.
	 */
	public static function overview( $period = '7d', $fresh = false ) {
		$period = in_array( $period, array( '24h', '7d', '30d' ), true ) ? $period : '7d';
		$key    = 'wpbl_aiov_' . $period;
		if ( ! $fresh ) {
			$hit = get_transient( $key );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}
		$out = self::build_overview( $period );
		set_transient( $key, $out, 2 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function flush() {
		foreach ( array( '24h', '7d', '30d' ) as $p ) {
			delete_transient( 'wpbl_aiov_' . $p );
		}
	}

	private static function build_overview( $period = '7d' ) {
		global $wpdb;
		$period = in_array( $period, array( '24h', '7d', '30d' ), true ) ? $period : '7d';
		$v      = WPBL_Bot_DB::t( 'bot_visitors' );
		$r      = WPBL_Bot_DB::t( 'bot_requests' );
		$span   = self::span( $period );
		$from   = WPBL_Bot_DB::ago( $span );
		$pfrom  = WPBL_Bot_DB::ago( 2 * $span );
		$cat    = self::catalog();
		$bucket = $span <= DAY_IN_SECONDS ? HOUR_IN_SECONDS : DAY_IN_SECONDS;
		$off    = (int) round( (float) get_option( 'gmt_offset', 0 ) * HOUR_IN_SECONDS );
		$start  = (int) ( floor( ( time() - $span + $off ) / $bucket ) * $bucket ) - $off;
		$nb     = max( 1, (int) ceil( ( time() - $start ) / $bucket ) );

		$all    = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(w),0) n, COALESCE(SUM(rt_ms * w),0) rt FROM %i WHERE ts >= %s', $r, $from ), ARRAY_A );
		$all_n  = (int) $all['n'];
		$all_rt = (int) $all['rt'];

		$rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT v.bot_name, v.verified, r.ip, r.path, r.ts, r.action, r.simulated, r.w, r.rt_ms, r.dbq, r.status
			FROM %i r INNER JOIN %i v ON v.id = r.visitor_id
			WHERE r.ts >= %s AND r.category = 'ai' ORDER BY r.id DESC LIMIT 60000", $r, $v, $from ), ARRAY_A );

		// Previous period (same length): per crawler, to show the trend.
		$prev_rows = (array) $wpdb->get_results( $wpdb->prepare( "SELECT v.bot_name, SUM(r.w) n FROM %i r INNER JOIN %i v ON v.id = r.visitor_id
			WHERE r.ts >= %s AND r.ts < %s AND r.category = 'ai' GROUP BY v.bot_name", $r, $v, $pfrom, $from ), ARRAY_A );
		$prev     = array();
		$prev_tot = 0;
		foreach ( $prev_rows as $p ) {
			$k            = self::key_for( $p['bot_name'] );
			$k            = '' === $k ? 'other:' . sanitize_title( $p['bot_name'] ? $p['bot_name'] : 'ai' ) : $k;
			$prev[ $k ]   = ( $prev[ $k ] ?? 0 ) + (int) $p['n'];
			$prev_tot    += (int) $p['n'];
		}

		$verify   = class_exists( 'WPBL_AI_Verify' );
		$bots     = array();
		$types    = array();
		$purposes = array( 'training' => 0, 'search' => 0, 'assistant' => 0, 'data' => 0 );
		$tl       = array( 'training' => array_fill( 0, $nb, 0 ), 'search' => array_fill( 0, $nb, 0 ), 'assistant' => array_fill( 0, $nb, 0 ), 'data' => array_fill( 0, $nb, 0 ) );
		$tot      = array( 'hits' => 0, 'pages' => 0, 'blocked' => 0, 'limited' => 0, 'rt' => 0, 'dbq' => 0, 'spoof' => 0, 'errors' => 0 );
		$pages    = array();
		$ips      = array();
		$hours    = array_fill( 0, 24, 0 );

		foreach ( $rows as $q ) {
			$k = self::key_for( $q['bot_name'] );
			if ( '' === $k ) {
				$k = 'other:' . sanitize_title( $q['bot_name'] ? $q['bot_name'] : 'ai' );
			}
			if ( ! isset( $bots[ $k ] ) ) {
				$meta       = $cat[ $k ] ?? array( 'name' => $q['bot_name'] ? $q['bot_name'] : __( 'Rastreador de IA', 'bots-lab-pro-bot-traffic-analyzer' ), 'company' => __( 'Desconocida', 'bots-lab-pro-bot-traffic-analyzer' ), 'purpose' => 'data', 'tokens' => array() );
				// Crawlers learnt from the community catalogue: purpose and operator from there.
				if ( ! isset( $cat[ $k ] ) && $verify && $q['bot_name'] ) {
					$ext = WPBL_AI_Verify::ext_info( $q['bot_name'] );
					if ( $ext ) {
						$meta['purpose'] = $ext['purpose'];
						$meta['company'] = '' !== $ext['operator'] ? $ext['operator'] : $meta['company'];
						$meta['tokens']  = array( $q['bot_name'] );
						$meta['ext']     = 1;
					}
				}
				$bots[ $k ] = array(
					'key'      => $k,
					'name'     => $meta['name'],
					'company'  => $meta['company'],
					'purpose'  => $meta['purpose'],
					'tokens'   => $meta['tokens'],
					'official' => ! empty( $meta['ranges'] ),
					'ext'      => ! empty( $meta['ext'] ) ? 1 : 0,
					'hits'     => 0,
					'pages'    => array(),
					'ips'      => array(),
					'last'     => 0,
					'first'    => PHP_INT_MAX,
					'blocked'  => 0,
					'limited'  => 0,
					'rt'       => 0,
					'dbq'      => 0,
					'errors'   => 0,
					'spoof'    => 0,
					'spoof_ips'=> array(),
					'types'    => array(),
					'top'      => array(),
					'spark'    => array_fill( 0, $nb, 0 ),
				);
			}
			$b    = &$bots[ $k ];
			$w    = max( 1, (int) $q['w'] );
			$t    = strtotime( $q['ts'] . ' UTC' );
			$type = self::content_type( $q['path'] );
			$i    = min( $nb - 1, max( 0, (int) floor( ( $t - $start ) / $bucket ) ) );
			$enf  = empty( $q['simulated'] );

			$b['hits']               += $w;
			$b['pages'][ $q['path'] ] = true;
			$b['ips'][ $q['ip'] ]     = true;
			$b['last']                = max( $b['last'], $t );
			$b['first']               = min( $b['first'], $t );
			$b['types'][ $type ]      = ( $b['types'][ $type ] ?? 0 ) + $w;
			$b['top'][ $q['path'] ]   = ( $b['top'][ $q['path'] ] ?? 0 ) + $w;
			$b['spark'][ $i ]        += $w;
			$b['rt']                 += (int) $q['rt_ms'] * $w;
			$b['dbq']                += (int) $q['dbq'] * $w;
			if ( (int) $q['status'] >= 400 ) {
				$b['errors']   += $w;
				$tot['errors'] += $w;
			}
			if ( $verify && ! isset( $b['spoof_ips'][ $q['ip'] ] ) && 0 !== strpos( $k, 'other:' ) && WPBL_AI_Verify::is_spoof( $k, $q['ip'] ) ) {
				$b['spoof_ips'][ $q['ip'] ] = true;
			}
			if ( isset( $b['spoof_ips'][ $q['ip'] ] ) ) {
				$b['spoof']   += $w;
				$tot['spoof'] += $w;
			}
			if ( $enf && in_array( $q['action'], array( 'block', 'ban' ), true ) ) {
				$b['blocked']   += $w;
				$tot['blocked'] += $w;
			} elseif ( $enf && in_array( $q['action'], array( 'throttle', 'challenge' ), true ) ) {
				$b['limited']   += $w;
				$tot['limited'] += $w;
			}
			$hours[ (int) gmdate( 'G', $t + $off ) ] += $w;
			$types[ $type ]             = ( $types[ $type ] ?? 0 ) + $w;
			$purposes[ $b['purpose'] ]  = ( $purposes[ $b['purpose'] ] ?? 0 ) + $w;
			$tl[ $b['purpose'] ][ $i ] += $w;
			$tot['hits']               += $w;
			$tot['rt']                 += (int) $q['rt_ms'] * $w;
			$tot['dbq']                += (int) $q['dbq'] * $w;
			$pages[ $q['path'] ]        = true;
			$ips[ $q['ip'] ]            = true;
			unset( $b );
		}

		/* ---------- Traffic the AI assistants send back (human visits with an AI referer) ---------- */
		$hosts = array();
		foreach ( self::referrers() as $hs ) {
			$hosts = array_merge( $hosts, $hs );
		}
		$like = array();
		$args = array( $r, $from );
		foreach ( $hosts as $h ) {
			$like[] = 'referer LIKE %s';
			$args[] = '%' . $wpdb->esc_like( $h ) . '%';
		}
		if ( ! $like ) {
			$like[] = '1=0';
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- $like holds only the fixed fragment 'referer LIKE %s'; every value is passed to prepare().
		// phpcs:disable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- the number of placeholders depends on the runtime list of values (IN list / optional filters); one value is passed for each placeholder.
		$ref_rows = (array) $wpdb->get_results( $wpdb->prepare(
			'SELECT referer, path, ip, ts, w FROM %i WHERE ts >= %s AND is_bot = 0 AND (' . implode( ' OR ', $like ) . ') ORDER BY id DESC LIMIT 30000',
			...$args
		), ARRAY_A );
		// phpcs:enable WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
		$ref      = array( 'visits' => 0, 'visitors' => array(), 'companies' => array(), 'pages' => array(), 'timeline' => array_fill( 0, $nb, 0 ) );
		foreach ( $ref_rows as $q ) {
			$co = self::referrer_company( $q['referer'] );
			if ( '' === $co ) {
				continue;
			}
			$w = max( 1, (int) $q['w'] );
			$t = strtotime( $q['ts'] . ' UTC' );
			$i = min( $nb - 1, max( 0, (int) floor( ( $t - $start ) / $bucket ) ) );
			$ref['visits']                 += $w;
			$ref['visitors'][ $q['ip'] ]    = true;
			$ref['companies'][ $co ]        = ( $ref['companies'][ $co ] ?? 0 ) + $w;
			$ref['pages'][ $q['path'] ]     = ( $ref['pages'][ $q['path'] ] ?? 0 ) + $w;
			$ref['timeline'][ $i ]         += $w;
		}
		arsort( $ref['companies'] );
		arsort( $ref['pages'] );
		$ref_pages = array();
		foreach ( array_slice( $ref['pages'], 0, 8, true ) as $p => $n ) {
			$ref_pages[] = array( 'path' => (string) $p, 'visits' => (int) $n );
		}

		// Value exchange per company: pages taken vs visitors sent back.
		$crawled = array();
		foreach ( $bots as $b ) {
			$crawled[ $b['company'] ] = ( $crawled[ $b['company'] ] ?? 0 ) + $b['hits'];
		}
		$exchange = array();
		foreach ( array_unique( array_merge( array_keys( $crawled ), array_keys( $ref['companies'] ) ) ) as $co ) {
			$c          = (int) ( $crawled[ $co ] ?? 0 );
			$s          = (int) ( $ref['companies'][ $co ] ?? 0 );
			$exchange[] = array(
				'company' => $co,
				'crawled' => $c,
				'sent'    => $s,
				// Requests taken for every visitor sent back (0 = sends visitors without crawling here).
				'ratio'   => $s ? round( $c / $s, 1 ) : ( $c ? -1 : 0 ),
			);
		}
		usort( $exchange, function ( $a, $b ) {
			return ( $b['crawled'] + $b['sent'] ) <=> ( $a['crawled'] + $a['sent'] );
		} );

		foreach ( $bots as &$b ) {
			arsort( $b['top'] );
			$top = array();
			foreach ( array_slice( $b['top'], 0, 6, true ) as $p => $n ) {
				$top[] = array( 'path' => (string) $p, 'hits' => (int) $n, 'type' => self::content_type( $p ) );
			}
			$b['top']       = $top;
			$b['pages']     = count( $b['pages'] );
			$b['ips']       = count( $b['ips'] );
			$b['spoof_ips'] = count( $b['spoof_ips'] );
			$b['first']     = PHP_INT_MAX === $b['first'] ? 0 : $b['first'];
			$b['prev']      = (int) ( $prev[ $b['key'] ] ?? 0 );
			$b['delta']     = $b['prev'] ? round( ( $b['hits'] - $b['prev'] ) / $b['prev'] * 100 ) : ( $b['hits'] ? 100 : 0 );
			$b['sent']      = (int) ( $ref['companies'][ $b['company'] ] ?? 0 );
			$b['verify']    = $verify && $b['official'] ? WPBL_AI_Verify::state( $b['key'] ) : '';
			arsort( $b['types'] );
		}
		unset( $b );
		$bots = array_values( $bots );
		usort( $bots, function ( $a, $b ) {
			return $b['hits'] <=> $a['hits'];
		} );

		// Crawlers that have not visited the site: they can still be set up (robots.txt, policy).
		$seen   = wp_list_pluck( $bots, 'key' );
		$absent = array();
		foreach ( $cat as $k => $c ) {
			if ( ! in_array( $k, $seen, true ) ) {
				$absent[] = array( 'key' => $k, 'name' => $c['name'], 'company' => $c['company'], 'purpose' => $c['purpose'], 'tokens' => $c['tokens'], 'robots_only' => ! empty( $c['robots_only'] ) );
			}
		}

		$labels = array();
		for ( $i = 0; $i < $nb; $i++ ) {
			$labels[] = $start + $i * $bucket;
		}
		arsort( $types );
		$companies = array_unique( wp_list_pluck( $bots, 'company' ) );

		return array(
			'period'    => $period,
			'bucket'    => $bucket,
			'totals'    => array(
				'hits'      => $tot['hits'],
				'pages'     => count( $pages ),
				'ips'       => count( $ips ),
				'bots'      => count( $bots ),
				'companies' => count( $companies ),
				'blocked'   => $tot['blocked'],
				'limited'   => $tot['limited'],
				'all'       => $all_n,
				'share'     => $all_n ? round( $tot['hits'] / $all_n * 100, 1 ) : 0,
				'prev'      => $prev_tot,
				'delta'     => $prev_tot ? round( ( $tot['hits'] - $prev_tot ) / $prev_tot * 100 ) : ( $tot['hits'] ? 100 : 0 ),
				'rt'        => $tot['rt'],
				'rt_share'  => $all_rt ? round( $tot['rt'] / $all_rt * 100, 1 ) : 0,
				'dbq'       => $tot['dbq'],
				'errors'    => $tot['errors'],
				'spoof'     => $tot['spoof'],
				'sent'      => $ref['visits'],
				'sent_visitors' => count( $ref['visitors'] ),
			),
			'bots'      => $bots,
			'absent'    => $absent,
			'types'     => $types,
			'purposes'  => $purposes,
			'hours'     => $hours,
			'timeline'  => array_merge( array( 't' => $labels ), $tl ),
			'referrals' => array(
				'visits'    => $ref['visits'],
				'visitors'  => count( $ref['visitors'] ),
				'companies' => $ref['companies'],
				'pages'     => $ref_pages,
				'timeline'  => $ref['timeline'],
			),
			'exchange'  => array_slice( $exchange, 0, 12 ),
			'verify'    => $verify ? WPBL_AI_Verify::summary() : null,
			'policy'    => self::default_policy(),
			'mode'      => WPBL_Firewall::settings()['mode'],
		);
	}

	/** Policy shown before anything is configured: every crawler allowed. */
	public static function default_policy() {
		return array(
			'configured' => 0,
			'bots'       => array(),
			'purposes'   => array(),
			'limits'     => array(),
			'default'    => 'allow',
			'limit'      => 20,
			'paths'      => '',
			'robots'     => 0,
			'spoof'      => 0,
			'tdm'        => 0,
			'tdm_policy' => '',
			'noai'       => 0,
			'llms'       => 0,
			'llms_text'  => '',
			'history'    => array(),
		);
	}
}
