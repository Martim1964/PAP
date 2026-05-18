<?php
use Dompdf\Dompdf;

session_start();
require_once __DIR__ . '/../includes/carrinho.php';
require_once __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../includes/db.php';

$itensCart = dd_carrinho_get(); // Buscar os itens do carrinho antes de serem limpos

// Criar variáveis para a fatura
$invoiceNumber = 'FAT-' . date('YmdHis') . '-' . rand(100, 999);
$invoiceDate = date('d/m/Y');
$total = 0;
$lineItemsHtml = '';

// Inserir na base de dados e preparar linhas da fatura
$user_id = $_SESSION['user_id'] ?? null;
foreach ($itensCart as $item) {
    guardar_encomenda($con, [
        'utilizador_id'  => $user_id,
        'bolo_slug'      => $item['bolo_id'],
        'bolo_nome'      => $item['nome'],
        'tamanho_slug'   => $item['tamanho'],
        'tamanho_label'  => $item['tamanho_label'],
        'massa_slug'     => $item['massa'] ?? '',
        'massa_label'    => $item['massa_label'] ?? '',
        'recheio_slug'   => $item['recheio'] ?? '',
        'recheio_label'  => $item['recheio_label'] ?? '',
        'data_evento'    => $item['data_evento'] ?? date('d-m-Y'),
        'observacoes'    => $item['observacoes'],
        'quantidade'     => (int)$item['quantidade'],
        'preco_unitario' => (float)$item['preco_unitario'],
    ]);

    $itemTotal = round((float)$item['preco_unitario'] * 1.23 * $item['quantidade'], 2);
    $total += $itemTotal;

    $lineItemsHtml .= '<tr>' .
        '<td>' . htmlspecialchars($item['nome']) . '</td>' .
        '<td>' . htmlspecialchars($item['tamanho_label']) . '</td>' .
        '<td>' . htmlspecialchars($item['massa_label'] ?? '') . '</td>' .
        '<td>' . htmlspecialchars($item['recheio_label'] ?? '') . '</td>' .
        '<td>' . htmlspecialchars($item['data_evento'] ?? '') . '</td>' .
        '<td style="text-align:center;">' . (int)$item['quantidade'] . '</td>' .
        '<td style="text-align:right;">€' . number_format((float)$item['preco_unitario'], 2, ',', '.') . '</td>' .
        '<td style="text-align:right;">€' . number_format($itemTotal, 2, ',', '.') . '</td>' .
    '</tr>';
}

// Limpar o carrinho pois os itens já foram guardados
dd_carrinho_limpar();

$totalFormatted = number_format($total, 2, ',', '.');
$clientName = htmlspecialchars($_SESSION['nome'] ?? 'Cliente');
$clientEmail = htmlspecialchars($_SESSION['user'] ?? '');

$invoiceHtml = <<<HTML
<!DOCTYPE html>
<html lang="pt">
<head>
    <meta charset="UTF-8">
    <title>Fatura {$invoiceNumber}</title>
</head>
<body>
    <h1>Fatura Nº {$invoiceNumber}</h1>
    <p>Data: {$invoiceDate}</p>
    <p>Cliente: {$clientName} ({$clientEmail})</p>
    <hr>
    <table border="1" cellspacing="0" cellpadding="5" width="100%">
        <thead>
            <tr>
                <th>Produto</th>
                <th>Tamanho</th>
                <th>Massa</th>
                <th>Recheio</th>
                <th>Evento</th>
                <th>Qtd.</th>
                <th>Unitário</th>
                <th>Total</th>
            </tr>
        </thead>
        <tbody>
            {$lineItemsHtml}
        </tbody>
    </table>
    <p><strong>Total pago (com IVA):</strong> €{$totalFormatted}</p>
</body>
</html>
HTML;

$dompdf = new Dompdf();
$dompdf->loadHtml($invoiceHtml);
$dompdf->setPaper('A4', 'portrait');
$dompdf->render();
$pdfOutput = $dompdf->output();

$invoicesDir = __DIR__ . '/../invoices';
if (!is_dir($invoicesDir)) {
    mkdir($invoicesDir, 0755, true);
}
file_put_contents($invoicesDir . '/fatura-' . $invoiceNumber . '.pdf', $pdfOutput);

// Enviar o email
$email = $_SESSION['user']; // Ir buscar o email que esta na sessao de utilizador
if ($email) {
    $mail = require_once __DIR__ . '/../includes/mailer.php';

    $mail->setFrom('martimdias.pap@gmail.com');
    $mail->addAddress($email);
    $mail->Subject = 'Obrigado pela sua encomenda!';
    $mail->addStringAttachment($pdfOutput, 'fatura-' . $invoiceNumber . '.pdf', 'base64', 'application/pdf');
    $mail->Body = <<<END
        <h2>Obrigado pela sua compra!</h2>
        <p>A sua encomenda foi registada com sucesso.</p>
        <p><strong>Fatura Nº:</strong> {$invoiceNumber}</p>
        <p><strong>Data:</strong> {$invoiceDate}</p>
        <p>O documento em PDF está em anexo.</p>
        <br>
        <strong>Resumo da encomenda:</strong>
        <table style="width:100%; border-collapse: collapse;">
            <thead>
                <tr>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Produto</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Tamanho</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Massa</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Recheio</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Data do Evento</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Qtd.</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:right;">Total s/IVA</th>
                    <th style="border: 1px solid #ccc; padding: 6px; text-align:left;">Total pago</th>
                </tr>
            </thead>
            <tbody>
                {$lineItemsHtml}
            </tbody>
        </table>
        <p style="margin-top: 15px;"><strong>Total pago:</strong> €{$totalFormatted}</p>
        <br>
        <p>Qualquer questão disponha!</p>
    END;
    try {
        $mail->send();
        ?>
        <script>
            alert('Obrigado pela sua compra. Verifique o seu email!');
            window.location.href = '../index.php';
        </script>;
        <?php
    } catch (Exception $e) {
        ?>
        <script>
            alert('Mensagem não enviada: <?= htmlspecialchars($mail->ErrorInfo) ?>');
            window.location.href = '../pages/compras-finalizar.php';
        </script>
        <?php
    }
} else {
    ?>
    <script>
        alert('Erro no pagamento!');
        window.location.href = '../pages/compras-finalizar.php';
    </script>;
    <?php
}


