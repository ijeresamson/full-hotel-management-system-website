<?php
// Variables expected: $res, $invoice, $paid, $balance, $roomLines, $serviceLines
?>
<div class="invoice" style="background:#fff;border:1px solid #e8d9a8;border-radius:12px;padding:28px;max-width:820px;font-family:Arial,sans-serif;color:#222">
  <table style="width:100%;margin-bottom:8px"><tr>
    <td style="vertical-align:top">
      <h2 style="margin:0;color:#b8860b"><?= e(SITE_NAME) ?></h2>
      <div style="font-size:12px;color:#666"><?= nl2br(e(setting('hotel_address', ''))) ?></div>
      <div style="font-size:12px;color:#666"><?= e(setting('hotel_phone', '')) ?></div>
    </td>
    <td style="vertical-align:top;text-align:right">
      <h2 style="margin:0">INVOICE</h2>
      <div><strong><?= e($invoice['invoice_number']) ?></strong></div>
      <div style="font-size:12px;color:#666">Issued <?= e(substr((string)$invoice['issued_at'], 0, 10)) ?></div>
      <div style="font-size:12px;color:#666">Booking <?= e($res['reference']) ?></div>
    </td>
  </tr></table>

  <h3 style="margin-bottom:4px">Bill to</h3>
  <div><?= e($res['first_name'] . ' ' . $res['last_name']) ?></div>
  <div style="font-size:12px;color:#666"><?= e($res['guest_email']) ?><?= $res['guest_phone'] ? ' · ' . e($res['guest_phone']) : '' ?></div>
  <?php if ($res['address'] || $res['city'] || $res['country']): ?>
    <div style="font-size:12px;color:#666"><?= e(implode(', ', array_filter([$res['address'], $res['city'], $res['country']]))) ?></div>
  <?php endif; ?>

  <table style="width:100%;margin-top:18px;border-collapse:collapse">
    <thead><tr style="background:#faf5e4">
      <th style="text-align:left;padding:8px">Description</th>
      <th style="padding:8px">Qty / nights</th>
      <th style="text-align:right;padding:8px">Rate</th>
      <th style="text-align:right;padding:8px">Amount</th>
    </tr></thead>
    <tbody>
    <?php foreach ($roomLines as $l): ?>
      <tr>
        <td style="padding:8px;border-bottom:1px solid #eee"><?= e($l['name']) ?><?= $l['room_number'] ? ' (Room ' . e($l['room_number']) . ')' : '' ?><br>
          <span style="font-size:12px;color:#666"><?= e($l['check_in']) ?> to <?= e($l['check_out']) ?></span></td>
        <td style="text-align:center;padding:8px;border-bottom:1px solid #eee"><?= (int)$res['nights'] ?></td>
        <td style="text-align:right;padding:8px;border-bottom:1px solid #eee"><?= money($l['nightly_rate']) ?></td>
        <td style="text-align:right;padding:8px;border-bottom:1px solid #eee"><?= money($l['line_total']) ?></td>
      </tr>
    <?php endforeach; ?>
    <?php foreach ($serviceLines as $l): ?>
      <tr>
        <td style="padding:8px;border-bottom:1px solid #eee"><?= e($l['name']) ?></td>
        <td style="text-align:center;padding:8px;border-bottom:1px solid #eee"><?= (int)$l['quantity'] ?></td>
        <td style="text-align:right;padding:8px;border-bottom:1px solid #eee"><?= money($l['unit_price']) ?></td>
        <td style="text-align:right;padding:8px;border-bottom:1px solid #eee"><?= money($l['total']) ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table>

  <table style="width:100%;margin-top:14px">
    <tr><td style="text-align:right;padding:4px">Subtotal</td><td style="text-align:right;padding:4px;width:140px"><?= money($res['subtotal']) ?></td></tr>
    <tr><td style="text-align:right;padding:4px">VAT</td><td style="text-align:right;padding:4px"><?= money($res['tax_total']) ?></td></tr>
    <tr><td style="text-align:right;padding:4px"><strong>Total</strong></td><td style="text-align:right;padding:4px"><strong><?= money($res['total_amount']) ?></strong></td></tr>
    <tr><td style="text-align:right;padding:4px">Paid</td><td style="text-align:right;padding:4px"><?= money($paid) ?></td></tr>
    <tr><td style="text-align:right;padding:4px"><strong>Balance due</strong></td><td style="text-align:right;padding:4px"><strong><?= money(max(0, $balance)) ?></strong></td></tr>
  </table>

  <p style="margin-top:24px;font-size:12px;color:#666">Thank you for staying with us. Status: <?= e(ucfirst($invoice['status'])) ?>.</p>
</div>
