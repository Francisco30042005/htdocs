<?php
/*
  DETALLE DE UN PEDIDO (index.php?p=pedido&id=12)
  Lo puede ver su dueño o un administrador. Si otro cliente cambia el id de la URL,
  obtener_pedido_si_permitido() devuelve null y no se muestra nada del pedido.
*/
if (!tiene_sesion_iniciada()) {
    header('Location: index.php?p=login');
    exit;
}
$pedido = obtener_pedido_si_permitido((int) ($_GET['id'] ?? 0));

if ($pedido) {
    $lineas = obtener_lineas_pedido($pedido['id']);
    // Importes: subtotal de las líneas (precio de cuando se compró), descuento de los cupones y envío
    $subtotal = 0;
    foreach ($lineas as $linea) {
        $subtotal += $linea['precio'] * $linea['cantidad'];
    }
    $descuento = round($subtotal * $pedido['descuento'] / 100, 2);
} else {
    http_response_code(404); // no existe o no es suyo: la misma respuesta en los dos casos
}

// Aviso de "Pedido confirmado" (se muestra una sola vez)
$mensaje_pedido = $_SESSION['mensaje_pedido'] ?? '';
unset($_SESSION['mensaje_pedido']);

mostrar_migas_de_pan([
    'Inicio' => 'index.php',
    (es_admin() ? 'Administración' : 'Mi cuenta') => es_admin() ? 'index.php?p=admin&seccion=pedidos' : 'index.php?p=mi-cuenta',
    ($pedido ? 'Pedido #' . $pedido['id'] : 'Pedido') => null,
]);
?>
    <div class="container-fluid">
        <div class="row px-xl-5">
            <?php if (!$pedido): ?>
                <div class="col">
                    <div class="bg-light p-30 text-center mb-5">
                        <h1 class="display-4 text-primary"><i class="fa fa-lock"></i></h1>
                        <h3 class="mb-3">Pedido no encontrado</h3>
                        <p class="mb-4">Ese pedido no existe o no pertenece a tu cuenta.</p>
                        <a class="btn btn-primary py-2 px-4" href="index.php?p=mi-cuenta">Ver mis pedidos</a>
                    </div>
                </div>
            <?php else: ?>
                <div class="col-12">
                    <?php if ($mensaje_pedido): ?>
                        <div class="alert alert-success"><i class="fa fa-check-circle mr-1"></i> <?= escapar_html($mensaje_pedido) ?></div>
                    <?php endif; ?>
                    <h2 class="section-title position-relative text-uppercase mb-4"><span class="bg-secondary pr-3">Pedido #<?= $pedido['id'] ?></span></h2>
                </div>

                <!-- Productos del pedido -->
                <div class="col-lg-8 table-responsive mb-5">
                    <table class="table table-light table-borderless table-hover mb-0">
                        <thead class="thead-dark">
                            <tr><th>Producto</th><th class="text-right">Precio</th><th class="text-center">Cantidad</th><th class="text-right">Total</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($lineas as $linea): ?>
                            <tr>
                                <td class="align-middle">
                                    <?php if ($linea['producto_id']): ?>
                                        <a class="text-dark" href="index.php?p=informacion-producto&amp;id=<?= (int) $linea['producto_id'] ?>"><?= escapar_html($linea['nombre']) ?></a>
                                    <?php else: ?>
                                        <?= escapar_html($linea['nombre']) ?> <small class="text-muted">(ya no está en el catálogo)</small>
                                    <?php endif; ?>
                                </td>
                                <td class="align-middle text-right"><?= formatear_precio($linea['precio']) ?></td>
                                <td class="align-middle text-center"><?= (int) $linea['cantidad'] ?></td>
                                <td class="align-middle text-right"><?= formatear_precio($linea['precio'] * $linea['cantidad']) ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Resumen -->
                <div class="col-lg-4 mb-5">
                    <div class="bg-light p-30">
                        <p class="mb-2"><b>Fecha:</b> <?= date('d/m/Y H:i', strtotime($pedido['fecha'])) ?></p>
                        <p class="mb-2"><b>Estado del envío:</b> <?php mostrar_estado_pedido($pedido['estado']); ?></p>
                        <p class="mb-2"><b>Pago:</b> <?php mostrar_estado_pago($pedido['estado_pago']); ?>
                            <br><small class="text-muted"><?= escapar_html(METODOS_PAGO[$pedido['metodo_pago']]) ?></small></p>
                        <?php if (es_admin()): ?>
                            <p class="mb-2"><b>Cliente:</b> <?= escapar_html($pedido['usuario']) ?>
                                <?= $pedido['email'] ? '<br><small class="text-muted">' . escapar_html($pedido['email']) . '</small>' : '' ?></p>
                        <?php endif; ?>
                        <p class="mb-3"><b>Dirección de envío:</b><br><?= escapar_html($pedido['direccion'] ?: '—') ?></p>
                        <div class="border-top pt-3">
                            <div class="d-flex justify-content-between mb-2"><span>Subtotal</span><span><?= formatear_precio($subtotal) ?></span></div>
                            <?php if ($pedido['descuento']): ?>
                                <div class="d-flex justify-content-between mb-2"><span>Descuento (<?= (int) $pedido['descuento'] ?> %)</span><span>−<?= formatear_precio($descuento) ?></span></div>
                            <?php endif; ?>
                            <div class="d-flex justify-content-between mb-2"><span>Envío</span><span><?= formatear_precio($pedido['envio']) ?></span></div>
                            <div class="d-flex justify-content-between border-top pt-2"><h5>Total</h5><h5><?= formatear_precio($pedido['total']) ?></h5></div>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
