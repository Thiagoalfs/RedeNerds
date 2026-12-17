<?php
/**
 * wiki_markdown_test.php
 * Regressão de parseMarkdownWiki(): evita double-escaping mantendo proteção XSS.
 */

declare(strict_types=1);

require_once __DIR__ . '/../wiki/wiki_helper.php';

echo "==> Executando testes de parseMarkdownWiki...\n";

// 1. Links externos e internos sem double-escaping
$linkHtml = parseMarkdownWiki("[Player's Guide](https://example.com/a?x=1&y=2)\n\n[Local's Page](/wiki/guia?a=1&b=2)");
assert(strpos($linkHtml, '&amp;#039;') === false, 'Link não deve ter apostrofo double-escaped');
assert(strpos($linkHtml, '&amp;amp;') === false, 'Link não deve ter & double-escaped');
assert(strpos($linkHtml, 'href="https://example.com/a?x=1&amp;y=2"') !== false, 'Href externo esperado');
assert(strpos($linkHtml, '>Player&#039;s Guide ') !== false, 'Texto do link externo esperado');
assert(strpos($linkHtml, 'href="/wiki/guia?a=1&amp;b=2"') !== false, 'Href interno esperado');
assert(strpos($linkHtml, '>Local&#039;s Page</a>') !== false, 'Texto do link interno esperado');
echo "  [PASS] Links externos e internos renderizados sem double-escaping.\n";

// 2. Imagens sem double-escaping e com onclick seguro para JS
$imgHtml = parseMarkdownWiki("![Player's Base](/assets/img.png?v=1&w=2)");
assert(strpos($imgHtml, '&amp;#039;') === false, 'Imagem não deve ter apostrofo double-escaped');
assert(strpos($imgHtml, '&amp;amp;') === false, 'Imagem não deve ter & double-escaped');
assert(strpos($imgHtml, 'src="/assets/img.png?v=1&amp;w=2"') !== false, 'Src da imagem esperado');
assert(strpos($imgHtml, 'alt="Player&#039;s Base"') !== false, 'Alt da imagem esperado');
assert(strpos($imgHtml, '<figcaption class="wiki-figcaption">Player&#039;s Base</figcaption>') !== false, 'Figcaption esperada');
assert(strpos($imgHtml, "onclick=\"abrirLightboxWiki('/assets/img.png?v=1&amp;w=2', 'Player\\&#039;s Base')\"") !== false, 'Onclick deve escapar aspa simples para JS sem double-escaping');

$xssImgHtml = parseMarkdownWiki("![x');alert(1);//](/a.png)");
assert(strpos($xssImgHtml, "onclick=\"abrirLightboxWiki('/a.png', 'x\\&#039;);alert(1);//')\"") !== false, 'Onclick deve impedir quebra de string JS');
echo "  [PASS] Imagens renderizadas sem double-escaping e com onclick seguro.\n";

// 3. Tabelas sem double-escaping
$tableMd = "| Item & Tipo | Autor |\n|---|---|\n| A & B | O'Brien |\n";
$tableHtml = parseMarkdownWiki($tableMd);
assert(strpos($tableHtml, '&amp;#039;') === false, 'Tabela não deve ter apostrofo double-escaped');
assert(strpos($tableHtml, '&amp;amp;') === false, 'Tabela não deve ter & double-escaped');
assert(strpos($tableHtml, '<th>Item &amp; Tipo</th>') !== false, 'Header da tabela esperado');
assert(strpos($tableHtml, '<td>A &amp; B</td>') !== false, 'Célula & da tabela esperada');
assert(strpos($tableHtml, '<td>O&#039;Brien</td>') !== false, 'Célula apostrofo da tabela esperada');
echo "  [PASS] Tabelas renderizadas sem double-escaping.\n";

// 4. Raw HTML/script continua escapado
$xssHtml = parseMarkdownWiki('<script>alert(1)</script>');
assert(strpos($xssHtml, '<script>') === false, 'Tag <script> crua não pode aparecer');
assert(strpos($xssHtml, '&lt;script&gt;alert(1)&lt;/script&gt;') !== false, 'Tag <script> deve ser HTML-escapada');
echo "  [PASS] HTML/script bruto permanece escapado.\n";

echo "✔ Todos os testes de parseMarkdownWiki passaram com sucesso!\n\n";
