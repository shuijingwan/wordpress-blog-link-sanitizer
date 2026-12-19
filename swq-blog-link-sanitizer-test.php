<?php
/** Offline tests using WordPress core's real HTML, block and hook APIs. */
declare( strict_types=1 );

if ( PHP_SAPI !== 'cli' || 2 !== $argc ) {
	fwrite( STDERR, "Usage: php swq-blog-link-sanitizer-test.php /path/to/local-wordpress-source\n" );
	exit( 1 );
}
$root = realpath( $argv[1] );
if ( false === $root || str_starts_with( $root . '/', '/data/wwwroot/' ) ) {
	throw new RuntimeException( 'Provide a local WordPress source snapshot.' );
}
define( 'ABSPATH', $root . '/' );
define( 'WPINC', 'wp-includes' );
foreach ( [
	'compat.php', 'compat-utf8.php', 'plugin.php', 'formatting.php', 'utf8.php', 'class-wp-error.php', 'class-wp-token-map.php',
	'html-api/html5-named-character-references.php', 'html-api/class-wp-html-attribute-token.php',
	'html-api/class-wp-html-span.php', 'html-api/class-wp-html-doctype-info.php',
	'html-api/class-wp-html-text-replacement.php', 'html-api/class-wp-html-decoder.php',
	'html-api/class-wp-html-tag-processor.php', 'class-wp-block-processor.php',
	'class-wp-block-parser-block.php', 'class-wp-block-parser-frame.php', 'class-wp-block-parser.php', 'blocks.php',
] as $file ) {
	require ABSPATH . WPINC . '/' . $file;
}
require __DIR__ . '/swq-blog-link-sanitizer.php';

function test_check( bool $condition, string $name ): void {
	if ( ! $condition ) {
		throw new RuntimeException( "FAIL: $name" );
	}
	echo "PASS: $name\n";
}

function check_content( string $name, string $before, string $expected ): void {
	$actual = SWQ_Blog_Link_Sanitizer::sanitize_content( $before );
	if ( $expected !== $actual ) {
		fwrite( STDERR, "Expected: $expected\nActual:   $actual\n" );
	}
	test_check( $expected === $actual, $name );
	test_check( $actual === SWQ_Blog_Link_Sanitizer::sanitize_content( $actual ), "$name: idempotent" );
}

$urls = [
	'first' => [ 'https://example.com/p?utm_source=chatgpt.com&tag=affiliate', 'https://example.com/p?tag=affiliate' ],
	'middle' => [ '/p?x=1&amp;utm_source=chatgpt.com&#38;tag=a%2Fb', '/p?x=1&#38;tag=a%2Fb' ],
	'last' => [ '/p?x=1&amp;utm_source=chatgpt.com#section', '/p?x=1#section' ],
	'only' => [ '/p?utm_source=chatgpt.com', '/p' ],
	'only with fragment' => [ '/p?utm_source=chatgpt.com#section', '/p#section' ],
	'repeated' => [ '/p?utm_source=chatgpt.com&amp;x=1&amp;utm_source=chatgpt.com&amp;x=2&amp;utm_source=chatgpt.com#f', '/p?x=1&amp;x=2#f' ],
	'all repeated' => [ '/p?utm_source=chatgpt.com&amp;utm_source=chatgpt.com#f', '/p#f' ],
	'affiliate and encoding' => [ 'https://www.amazon.com/dp/B0EXAMPLE?tag=swq-20&amp;linkCode=ll1&amp;ascsubtag=a%2Fb%26c%3D%2B&amp;utm_source=chatgpt.com&amp;tag=second&amp;ref_=as_li_ss_tl&amp;q=hello+world&amp;empty=&amp;flag#reviews', 'https://www.amazon.com/dp/B0EXAMPLE?tag=swq-20&amp;linkCode=ll1&amp;ascsubtag=a%2Fb%26c%3D%2B&amp;tag=second&amp;ref_=as_li_ss_tl&amp;q=hello+world&amp;empty=&amp;flag#reviews' ],
	'case sensitive' => [ '/p?UTM_SOURCE=chatgpt.com&utm_source=ChatGPT.com&utm_source=chatgpt.com.evil&utm_source=other&utm_source=chatgpt.com', '/p?UTM_SOURCE=chatgpt.com&utm_source=ChatGPT.com&utm_source=chatgpt.com.evil&utm_source=other' ],
	'encoding of target' => [ '/p?%75tm_source=chatgpt%2Ecom&amp;utm%5Fsource=chatgpt.com&amp;q=%2526', '/p?q=%2526' ],
	'mixed character references' => [ '/p&#63;utm_source&#61;chatgpt&#46;com&AMP;x=1&#x26;y=2&num;f', '/p&#63;x=1&#x26;y=2&num;f' ],
	'encoded amp in value' => [ '/p?q=utm_source%3Dchatgpt.com%26x%3D1&amp;utm_source=chatgpt.com', '/p?q=utm_source%3Dchatgpt.com%26x%3D1' ],
	'entity in value' => [ '/p?x=a&#x3f;b&copy;&quot;c&amp;utm_source=chatgpt.com&amp;z=1', '/p?x=a&#x3f;b&copy;&quot;c&amp;z=1' ],
	'no false nested parameter' => [ '/p?redirect=https%3A%2F%2Fa%3Futm_source%3Dchatgpt.com&amp;utm_source[]=chatgpt.com&amp;utm_source=chatgpt.com%2B&amp;utm_source=chatgpt.com=more', '/p?redirect=https%3A%2F%2Fa%3Futm_source%3Dchatgpt.com&amp;utm_source[]=chatgpt.com&amp;utm_source=chatgpt.com%2B&amp;utm_source=chatgpt.com=more' ],
	'path and fragment untouched' => [ '/utm_source=chatgpt.com#x?utm_source=chatgpt.com', '/utm_source=chatgpt.com#x?utm_source=chatgpt.com' ],
	'empty fields' => [ '/p?&utm_source=chatgpt.com&&x=1&', '/p?&&x=1&' ],
	'query-only' => [ '?utm_source=chatgpt.com#f', '?#f' ],
	'query-only with no fragment' => [ '?utm_source=chatgpt.com', '?' ],
	'semicolon in value' => [ '/p?ref=1;utm_source=chatgpt.com&x=2', '/p?ref=1;utm_source=chatgpt.com&x=2' ],
	'scheme relative' => [ '//example.com/p?utm_source=chatgpt.com', '//example.com/p' ],
	'relative path' => [ 'docs/readme?utm_source=chatgpt.com', 'docs/readme' ],
	'non-web scheme' => [ 'javascript:fn()?utm_source=chatgpt.com', 'javascript:fn()?utm_source=chatgpt.com' ],
	'query fragment with amp' => [ '/p?utm_source=chatgpt.com#?x=1&amp;y=2', '/p#?x=1&amp;y=2' ],
	'no target' => [ '/p?utm_source=google&amp;utm_medium=chatgpt.com&amp;tag=a%2F%2b#f', '/p?utm_source=google&amp;utm_medium=chatgpt.com&amp;tag=a%2F%2b#f' ],
];
foreach ( $urls as $name => [ $before, $after ] ) {
	check_content( $name, '<A class="x" HREF = "' . $before . '" data-x="keep">中文 &amp; English</A>', '<A class="x" HREF = "' . $after . '" data-x="keep">中文 &amp; English</A>' );
}
check_content( 'single quote and literal backslash', "<a href='/x?utm_source=chatgpt.com&amp;x=a\\b'>Link</a>", "<a href='/x?x=a\\b'>Link</a>" );
check_content( 'unquoted href', '<a href=https://example.com/?utm_source=chatgpt.com&amp;ref=1 rel=nofollow>Link</a>', '<a href=https://example.com/?ref=1 rel=nofollow>Link</a>' );
check_content( 'query-only unquoted href', '<a href=?utm_source=chatgpt.com rel=nofollow>Link</a>', '<a href=? rel=nofollow>Link</a>' );
check_content( 'image map hyperlink', '<area shape="rect" href="/map?utm_source=chatgpt.com">', '<area shape="rect" href="/map">' );
check_content( 'attribute string is not a tag', '<div title=\'<a href="/p?utm_source=chatgpt.com">\'>Keep</div><a title=\'href="/p?utm_source=chatgpt.com"\' href="/p?utm_source=chatgpt.com">Go</a>', '<div title=\'<a href="/p?utm_source=chatgpt.com">\'>Keep</div><a title=\'href="/p?utm_source=chatgpt.com"\' href="/p">Go</a>' );

$dirty = '<a href="/p?utm_source=chatgpt.com&amp;tag=affiliate">文档</a>';
$clean = '<a href="/p?tag=affiliate">文档</a>';
$protected = <<<HTML
<!-- Plain text: {$dirty} -->
<p>https://example.com/?utm_source=chatgpt.com &lt;a href="/p?utm_source=chatgpt.com"&gt; [link](/p?utm_source=chatgpt.com)</p>
<img src="/p?utm_source=chatgpt.com" alt="utm_source=chatgpt.com"><div data-href="/p?utm_source=chatgpt.com"></div>
<link href="/p?utm_source=chatgpt.com"><object data="/p?utm_source=chatgpt.com"></object>
<script>var link = '{$dirty}';</script><style>/* {$dirty} */</style><textarea>{$dirty}</textarea>
<pre>{$dirty}</pre><code>{$dirty}</code><kbd>{$dirty}</kbd><samp>{$dirty}</samp><template>{$dirty}</template>
<!-- wp:code --><div>{$dirty}</div><!-- /wp:code -->
<!-- wp:preformatted --><pre>{$dirty}</pre><!-- /wp:preformatted -->
<!-- wp:kevinbatdorf/code-block-pro {"language":"plaintext","code":"/p?utm_source=chatgpt.com","codeHTML":"\\u003ca href=\\u0022/p?utm_source=chatgpt.com\\u0022\\u003e"} --><div>{$dirty}</div><!-- /wp:kevinbatdorf/code-block-pro -->
<!-- wp:kevinbatdorf/code-block-pro {"language":"html"} --><div>{$dirty}</div><!-- /wp:kevinbatdorf/code-block-pro -->
<!-- wp:syntaxhighlighter/code --><div>{$dirty}</div><!-- /wp:syntaxhighlighter/code -->
<!-- wp:embed {"url":"https://example.com/?utm_source=chatgpt.com"} --><figure class="wp-block-embed"><div class="wp-block-embed__wrapper">https://example.com/?utm_source=chatgpt.com</div></figure><!-- /wp:embed -->
HTML;
check_content( 'protected plain text, raw HTML, code and nonlink attributes', $protected . $dirty, $protected . $clean );
check_content( 'plaintext HTML element to EOF', '<plaintext>' . $dirty, '<plaintext>' . $dirty );
check_content( 'protected empty and unrelated content', $protected, $protected );

$nested_before = '<!-- wp:group {"layout":{"type":"constrained"}} --><div class="wp-block-group">' . "\n" . '<!-- wp:paragraph --><p>中文 ' . $dirty . '</p><!-- /wp:paragraph -->' . "\n" . '<!-- wp:buttons --><div class="wp-block-buttons"><!-- wp:button --><div class="wp-block-button"><a class="wp-block-button__link wp-element-button" href="https://example.com/?utm_source=chatgpt.com">Read</a></div><!-- /wp:button --></div><!-- /wp:buttons -->' . "\n" . '<!-- wp:image {"id":7,"linkDestination":"custom"} --><figure class="wp-block-image"><a href="/x?utm_source=chatgpt.com"><img src="/x?utm_source=chatgpt.com" class="wp-image-7" alt=""/></a></figure><!-- /wp:image --></div><!-- /wp:group -->';
$nested_after = str_replace( [ $dirty, 'href="https://example.com/?utm_source=chatgpt.com"', 'href="/x?utm_source=chatgpt.com"' ], [ $clean, 'href="https://example.com/"', 'href="/x"' ], $nested_before );
check_content( 'nested Gutenberg paragraph, button and image', $nested_before, $nested_after );

$file_before = <<<'HTML'
<!-- wp:file { "href":"https:\/\/example.com\/manual.pdf?tag=a%2Fb\u0026utm_source=chatgpt.com\u0026tag=z#p", "displayPreview":true, "metadata":{"href":"/p?utm_source=chatgpt.com"},"previewHeight":600} -->
<div class="wp-block-file"><object class="wp-block-file__embed" data="https://example.com/manual.pdf?tag=a%2Fb&amp;utm_source=chatgpt.com&amp;tag=z#p" type="application/pdf" style="width:100%;height:600px" aria-label="Manual"></object><a id="wp-block-file--media-1" href="/custom?utm_source=chatgpt.com">Manual</a><a href="https://example.com/manual.pdf?tag=a%2Fb&amp;utm_source=chatgpt.com&amp;tag=z#p" class="wp-block-file__button wp-element-button" download aria-describedby="wp-block-file--media-1">Download</a></div>
<!-- /wp:file -->
HTML;
$file_after = str_replace( [ '\u0026utm_source=chatgpt.com', '&amp;utm_source=chatgpt.com', 'href="/custom?utm_source=chatgpt.com"' ], [ '', '', 'href="/custom"' ], $file_before );
check_content( 'core/file JSON href, HTML download, text link, preview and nested metadata', $file_before, $file_after );
$file_block = parse_blocks( $file_after )[0];
$tags = new WP_HTML_Tag_Processor( $file_block['innerHTML'] );
test_check( $tags->next_tag( 'OBJECT' ) && $file_block['attrs']['href'] === $tags->get_attribute( 'data' ), 'file block preview agrees with stored href' );
test_check( $tags->next_tag( 'A' ) && '/custom' === $tags->get_attribute( 'href' ) && $tags->next_tag( 'A' ) && $file_block['attrs']['href'] === $tags->get_attribute( 'href' ), 'file block download agrees with stored href; text link stays independent' );
$query_file = '<!-- wp:file {"href":"?utm_source=chatgpt.com","displayPreview":true} --><div class="wp-block-file"><object class="wp-block-file__embed" data="?utm_source=chatgpt.com"></object><a href="?utm_source=chatgpt.com" download>Download</a></div><!-- /wp:file -->';
check_content( 'query-only file keeps nonempty relative destination in all representations', $query_file, str_replace( '?utm_source=chatgpt.com', '?', $query_file ) );
$dynamic_before = <<<'HTML'
<!-- wp:navigation-link {"label":"Docs","url":"https:\/\/example.com\/x?utm_source=chatgpt.com\u0026tag=one\u0026tag=two#f","description":"/x?utm_source=chatgpt.com"} /-->
<!-- wp:navigation-submenu {"label":"More","url":"/p?utm_source=chatgpt.com"} --><!-- wp:navigation-link {"url":"/child?utm_source=chatgpt.com"} /--><!-- /wp:navigation-submenu -->
<!-- wp:social-link {"url":"https://example.com/?utm_source=chatgpt.com","service":"chain"} /-->
HTML;
$dynamic_after = str_replace( [ '?utm_source=chatgpt.com\u0026tag', '"url":"/p?utm_source=chatgpt.com"', '"url":"/child?utm_source=chatgpt.com"', '"url":"https://example.com/?utm_source=chatgpt.com"' ], [ '?tag', '"url":"/p"', '"url":"/child"', '"url":"https://example.com/"' ], $dynamic_before );
check_content( 'dynamic link attributes and unrelated description', $dynamic_before, $dynamic_after );

foreach ( [ 'draft', 'pending', 'publish', 'future', 'private' ] as $status ) {
	$data = wp_slash( [ 'post_type' => 'post', 'post_status' => $status, 'post_content' => $nested_before . $file_before . $protected, 'post_title' => 'Title \\ "utm_source=chatgpt.com"', 'post_excerpt' => $dirty, 'post_author' => 42 ] );
	$expected = $data;
	$expected['post_content'] = wp_slash( $nested_after . $file_after . $protected );
	$actual = apply_filters( 'wp_insert_post_data', $data, $data, $data, true );
	test_check( $actual === $expected, "$status: real hook uses slashed content only" );
	test_check( wp_unslash( $actual['post_content'] ) === $nested_after . $file_after . $protected, "$status: stored body matches exactly after unslash" );
}
foreach ( [ 'page', 'revision', 'attachment', 'wp_navigation', 'custom_post' ] as $type ) {
	$data = wp_slash( [ 'post_type' => $type, 'post_content' => $dirty ] );
	test_check( $data === apply_filters( 'wp_insert_post_data', $data ), "$type unchanged" );
}
$data = wp_slash( [ 'post_type' => 'post', 'post_content' => $protected ] );
test_check( $data === apply_filters( 'wp_insert_post_data', $data ), 'no target hyperlink: slashed body and all data unchanged' );
