
<?php

require_once __DIR__ . '/../models/Relatorio.php';
require_once __DIR__ . '/../models/Estoque.php';

class RelatorioController
{
    /**
     * Exibe a página de relatórios.
     */
    public function index(): void
    {
        $this->check();

        $relatorioModel = new Relatorio();
        $estoqueModel = new Estoque();

        $topProdutos = $relatorioModel->topProdutosMaisVendidos();
        $fornecedores = $relatorioModel->fornecedoresComMaisEntregas();
        $entradas = $relatorioModel->entradasRecentes();
        $baixoEstoque = $estoqueModel->listarBaixoEstoque();

        require_once __DIR__ . '/../views/relatorios.php';
    }


    /**
     * Gera e disponibiliza o relatório em PDF.
     */
    public function exportarPDF(): void
    {
        $this->check();

        // Carrega a biblioteca Dompdf.
        $autoload = __DIR__ . '/../vendor/autoload.php';

        if (!file_exists($autoload)) {
            error_log('Dompdf não encontrado. Verifique a instalação do Composer.');

            http_response_code(500);
            exit('Não foi possível gerar o PDF. Verifique a instalação do Dompdf.');
        }

        require_once $autoload;

        // Busca os dados atualizados.
        $relatorioModel = new Relatorio();
        $estoqueModel = new Estoque();

        $topProdutos = $relatorioModel->topProdutosMaisVendidos();
        $fornecedores = $relatorioModel->fornecedoresComMaisEntregas();
        $entradas = $relatorioModel->entradasRecentes();
        $baixoEstoque = $estoqueModel->listarBaixoEstoque();

        // Monta o HTML que será convertido em PDF.
        ob_start();

        require __DIR__ . '/../views/relatorio_pdf.php';

        $html = ob_get_clean();

        // Configura o Dompdf.
        $options = new \Dompdf\Options();

        $options->set('isRemoteEnabled', false);
        $options->set('defaultFont', 'DejaVu Sans');

        $dompdf = new \Dompdf\Dompdf($options);

        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'portrait');
        $dompdf->render();

        // Disponibiliza o arquivo PDF para download.
        $dompdf->stream('relatorio-magic-donuts.pdf', [
            'Attachment' => true
        ]);

        exit;
    }

     public function exportarExcel(): void
{
    $this->check();

    $relatorioModel = new Relatorio();
    $estoqueModel   = new Estoque();

    $topProdutos  = $relatorioModel->topProdutosMaisVendidos();
    $fornecedores = $relatorioModel->fornecedoresComMaisEntregas();
    $entradas     = $relatorioModel->entradasRecentes();
    $baixoEstoque = $estoqueModel->listarBaixoEstoque();

    while (ob_get_level() > 0) {
        ob_end_clean();
    }

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="relatorio-magic-donuts.csv"');
    header('Pragma: no-cache');
    header('Expires: 0');

    // BOM para o Excel reconhecer UTF-8 (nada pode vir antes dele)
    echo "\xEF\xBB\xBF";

    $saida = fopen('php://output', 'w');

    $data = function ($valor): string {
        return $valor ? date('d/m/Y', strtotime((string) $valor)) : '';
    };

    // 1234.5 -> 1234,50 (o Excel em português lê como número)
    $dinheiro = function ($valor): string {
        return number_format((float) $valor, 2, ',', '');
    };

    // Protege contra fórmulas no Excel (=, +, -, @)
    $texto = function ($valor): string {
        $valor = (string) $valor;
        if ($valor !== '' && strpos('=+-@', $valor[0]) !== false) {
            return "'" . $valor;
        }
        return $valor;
    };

    // Procura o nome do produto em linhas de estoque
    $nomeProduto = function (array $linha) use ($texto): string {
        foreach (['produto_nome', 'nome_produto', 'produto', 'nome'] as $chave) {
            if (!empty($linha[$chave])) {
                return $texto($linha[$chave]);
            }
        }
        foreach ($linha as $chave => $valor) {
            if (
                is_string($valor) && $valor !== '' && !is_numeric($valor)
                && (stripos($chave, 'nome') !== false || stripos($chave, 'produto') !== false)
            ) {
                return $texto($valor);
            }
        }
        return '';
    };

    fputcsv($saida, ['Relatório Magic Donuts'], ';');
    fputcsv($saida, ['Gerado em', date('d/m/Y H:i')], ';');
    fputcsv($saida, [], ';');

    // 1) Produtos mais vendidos
    fputcsv($saida, ['PRODUTOS MAIS VENDIDOS'], ';');
    fputcsv($saida, ['Produto', 'Quantidade Vendida'], ';');
    if (empty($topProdutos)) {
        fputcsv($saida, ['Nenhum produto vendido.'], ';');
    }
    foreach ($topProdutos as $l) {
        fputcsv($saida, [
            $texto($l['nome']),
            (int) $l['total_vendido'],
        ], ';');
    }
    fputcsv($saida, [], ';');

    // 2) Fornecedores com mais entregas
    fputcsv($saida, ['FORNECEDORES COM MAIS ENTREGAS'], ';');
    fputcsv($saida, ['Fornecedor', 'Total de Entradas', 'Valor Total (R$)'], ';');
    if (empty($fornecedores)) {
        fputcsv($saida, ['Nenhuma entrega registrada.'], ';');
    }
    foreach ($fornecedores as $l) {
        fputcsv($saida, [
            $texto($l['nome']),
            (int) $l['total_entradas'],
            $dinheiro($l['valor_total']),
        ], ';');
    }
    fputcsv($saida, [], ';');

    // 3) Entradas recentes
    fputcsv($saida, ['ENTRADAS RECENTES'], ';');
    fputcsv($saida, ['Nº', 'Data', 'Fornecedor', 'Valor Total (R$)'], ';');
    if (empty($entradas)) {
        fputcsv($saida, ['Nenhuma entrada recente.'], ';');
    }
    foreach ($entradas as $l) {
        fputcsv($saida, [
            $l['id'],
            $data($l['data']),
            $texto($l['fornecedor_nome']),
            $dinheiro($l['valor_total']),
        ], ';');
    }
    fputcsv($saida, [], ';');

    // 4) Produtos com baixo estoque
    fputcsv($saida, ['PRODUTOS COM BAIXO ESTOQUE'], ';');
    fputcsv($saida, ['Produto', 'Quantidade em Estoque', 'Estoque Mínimo'], ';');
    if (empty($baixoEstoque)) {
        fputcsv($saida, ['Nenhum produto com baixo estoque.'], ';');
    }
    foreach ($baixoEstoque as $l) {
        fputcsv($saida, [
            $nomeProduto($l),
            $l['quantidade'] ?? '',
            $l['minimo'] ?? '',
        ], ';');
    }

    fclose($saida);
    exit;
}

    /**
     * Verifica se o usuário está autenticado.
     */
    private function check(): void
    {
        if (!isset($_SESSION['usuario_id'])) {
            header("Location: index.php?controller=auth&action=form");
            exit;
        }
    }
}
