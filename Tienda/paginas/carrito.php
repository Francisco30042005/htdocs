<?php
/*
  CARRITO (index.php?p=carrito)
  Recibe los botones "Añadir al carrito" de toda la tienda y los de esta página:
  cambiar cantidades, quitar, vaciar, cupones y confirmar el pedido.
  Las cantidades nunca pasan de las existencias de cada producto.

  Confirmar el pedido (hay que haber iniciado sesión y tener dirección de envío):
    · Pago simulado: se crea el pedido ya pagado y se va a su página (index.php?p=pedido&id=...).
    · Stripe: se crea el pedido "pendiente de pago" y se va a pagar a Stripe. Stripe vuelve aquí:
        ?pago=ok&pedido=12         -> el servidor comprueba el pago con Stripe y confirma el pedido
        ?pago=cancelado&pedido=12  -> el pedido se anula y las unidades vuelven al stock
  Ver el apartado 7 de funciones.php.
*/

// Los avisos se guardan en la sesión y se enseñan una vez, después de recargar la página
function avisar_carrito(bool $ok, string $texto): void
{
    $_SESSION['mensaje_carrito'] = ['ok' => $ok, 'texto' => $texto];
}

// ---- Botones del carrito ----
$accion = $_POST['accion'] ?? '';
if ($accion !== '' && !tiene_token_csrf_valido()) {
    // Sin el token de seguridad (formulario de otra web o página caducada) no se hace nada
    avisar_carrito(false, 'No se ha podido completar la acción porque la página había caducado. Vuelve a intentarlo.');
    header('Location: index.php?p=carrito');
    exit;
}
if ($accion !== '') {
    $avisos = [];

    if ($accion === 'anadir') {
        $avisos[] = anadir_al_carrito((int) ($_POST['id'] ?? 0), trim((string) ($_POST['cantidad'] ?? '1')));
    }

    // "Actualizar" y "Confirmar pedido" guardan primero las cantidades escritas en la tabla
    if ($accion === 'actualizar' || $accion === 'finalizar') {
        foreach ((array) ($_POST['cantidad'] ?? []) as $id => $cantidad) {
            $avisos[] = cambiar_cantidad_carrito((int) $id, trim((string) $cantidad));
        }
        if (isset($_POST['quitar'])) {
            cambiar_cantidad_carrito((int) $_POST['quitar'], '0');
        }
    }

    if ($accion === 'vaciar') {
        $_SESSION['carrito'] = [];
    }

    if ($accion === 'aplicar_cupon') {
        $codigo = strtoupper(trim($_POST['codigo'] ?? ''));
        if (in_array($codigo, $_SESSION['cupones'] ?? [])) {
            $avisos[] = 'Ese cupón ya está aplicado.';
        } elseif (obtener_descuento_cupon($codigo) > 0) {
            $_SESSION['cupones'][] = $codigo;
        } else {
            $avisos[] = 'Ese código de descuento no es válido.';
        }
    }

    if ($accion === 'quitar_cupon') {
        $_SESSION['cupones'] = array_diff($_SESSION['cupones'] ?? [], [$_POST['codigo'] ?? '']);
    }

    $avisos = array_filter($avisos); // quita los '' (los que han ido bien)
    if ($avisos) {
        avisar_carrito(false, implode(' ', $avisos));
    }

    if ($accion === 'finalizar' && !$avisos) {
        $metodo = $_POST['metodo_pago'] ?? 'simulado';
        if (!tiene_sesion_iniciada()) {
            // Se va al login; el carrito sigue en la sesión y al entrar se vuelve aquí
            $_SESSION['volver_al_carrito'] = true;
            header('Location: index.php?p=login');
            exit;
        }
        if (obtener_direccion_envio() === '') {
            // Sin dirección de envío no se puede comprar: se va a "Mi cuenta" a escribirla
            // y, al guardarla, se vuelve aquí (el carrito sigue guardado)
            $_SESSION['volver_al_carrito'] = true;
            header('Location: index.php?p=mi-cuenta');
            exit;
        }
        if (!isset(METODOS_PAGO[$metodo])) {
            avisar_carrito(false, 'Elige una forma de pago.');
        } elseif ($metodo === 'stripe' && !stripe_configurado()) {
            avisar_carrito(false, 'El pago con tarjeta no está configurado (falta config-stripe.php). Elige el pago simulado.');
        } else {
            anular_pedidos_sin_pagar(); // pedidos de Stripe que se quedaron sin pagar
            $pedido = crear_pedido($metodo);
            if (isset($pedido['error'])) {
                avisar_carrito(false, $pedido['error']);
            } elseif ($metodo === 'simulado') {
                vaciar_carrito();
                $_SESSION['mensaje_pedido'] = '¡Pedido confirmado! Gracias por tu compra. Pagarás al recibirlo (pago simulado).';
                header('Location: index.php?p=pedido&id=' . $pedido['id']);
                exit;
            } else {
                $pago = crear_pago_stripe($pedido['id']);
                if (isset($pago['url'])) {
                    header('Location: ' . $pago['url']); // a la página de pago de Stripe
                    exit;
                }
                cancelar_pedido($pedido['id'], 'error'); // no se ha podido ir a Stripe: se anula
                avisar_carrito(false, $pago['error']);
            }
        }
    }

    // Se recarga la página para que al pulsar F5 no se repita la acción
    header('Location: index.php?p=carrito');
    exit;
}

// ---- Vuelta desde Stripe (?pago=ok o ?pago=cancelado) ----
if (isset($_GET['pago'], $_GET['pedido']) && tiene_sesion_iniciada()) {
    $id_pedido = (int) $_GET['pedido'];
    if ($_GET['pago'] === 'ok') {
        $resultado = confirmar_pago_stripe($id_pedido);
        if ($resultado['ok']) {
            $_SESSION['mensaje_pedido'] = $resultado['texto'];
            header('Location: index.php?p=pedido&id=' . $id_pedido);
            exit;
        }
        avisar_carrito(false, $resultado['texto']);
    } else {
        cancelar_pago_stripe($id_pedido);
        avisar_carrito(false, 'Has cancelado el pago, así que el pedido se ha anulado. Tu carrito sigue guardado por si quieres intentarlo de nuevo.');
    }
    header('Location: index.php?p=carrito');
    exit;
}

// ---- Datos para pintar el carrito ----
$avisos_stock = ajustar_carrito_al_stock(); // por si alguien ha comprado mientras tanto
$importes = calcular_importes_carrito();      // todos los importes se calculan en el servidor
$lineas = $importes['lineas'];

// Dirección a la que se enviará el pedido (vacía si no se ha iniciado sesión o no la tiene)
$direccion_envio = tiene_sesion_iniciada() ? obtener_direccion_envio() : '';

// Aviso guardado antes de recargar (cupón no válido, pago recibido...). Se muestra una sola vez.
$mensaje_carrito = $_SESSION['mensaje_carrito'] ?? null;
unset($_SESSION['mensaje_carrito']);

mostrar_migas_de_pan([
    'Inicio' => 'index.php',
    'Tienda' => 'index.php?p=tienda',
    'Carrito' => null,
]);
?>
    <!-- Carrito Start -->
    <div class="container-fluid">
        <?php if ($mensaje_carrito): ?>
        <div class="row px-xl-5">
            <div class="col">
                <div class="alert alert-<?= $mensaje_carrito['ok'] ? 'success' : 'danger' ?>"><?= escapar_html($mensaje_carrito['texto']) ?></div>
            </div>
        </div>
        <?php endif; ?>
        <?php if ($avisos_stock): ?>
        <div class="row px-xl-5">
            <div class="col">
                <div class="alert alert-warning"><?= escapar_html(implode(' ', $avisos_stock)) ?></div>
            </div>
        </div>
        <?php endif; ?>
        <?php if (!$lineas): ?>
        <div class="row px-xl-5">
            <div class="col">
                <div class="bg-light p-30 mb-5 text-center">
                    <h1 class="display-4 text-primary"><i class="fa fa-shopping-cart"></i></h1>
                    <h3 class="mb-3">Tu carrito está vacío</h3>
                    <p class="mb-4">Añade productos desde la tienda y aparecerán aquí.</p>
                    <a class="btn btn-primary py-2 px-4" href="index.php?p=tienda">Ir a la tienda</a>
                </div>
            </div>
        </div>
        <?php else: ?>
        <div class="row px-xl-5">
            <div class="col-lg-8 table-responsive mb-5">
                <form id="form-carrito" action="index.php?p=carrito" method="post">
                    <input type="hidden" name="accion" value="actualizar">
                    <?= campo_csrf() ?>
                    <!-- Botón por defecto: al pulsar Intro en una cantidad se actualiza el carrito -->
                    <button type="submit" style="position: absolute; left: -9999px;" tabindex="-1" aria-hidden="true"></button>
                    <table class="table table-light table-borderless table-hover text-center mb-0">
                        <thead class="thead-dark">
                            <tr>
                                <th>Productos</th>
                                <th>Precio</th>
                                <th>Cantidad</th>
                                <th>Total</th>
                                <th>Quitar</th>
                            </tr>
                        </thead>
                        <tbody class="align-middle">
                            <?php foreach ($lineas as $linea): ?>
                                <?php $producto = $linea['producto']; $id = (int) $producto['id']; ?>
                            <tr>
                                <td class="align-middle text-left">
                                    <a href="<?= escapar_html(obtener_url_producto($producto)) ?>" class="text-dark">
                                        <img src="<?= escapar_html(obtener_imagen_producto($producto)) ?>" alt="<?= escapar_html($producto['nombre']) ?>" style="width: 50px;">
                                        <?= escapar_html($producto['nombre']) ?>
                                    </a>
                                </td>
                                <td class="align-middle"><?= formatear_precio($linea['precio']) ?></td>
                                <td class="align-middle">
                                    <div class="input-group quantity mx-auto" style="width: 100px;">
                                        <div class="input-group-btn">
                                            <button class="btn btn-sm btn-primary btn-minus" type="button">
                                            <i class="fa fa-minus"></i>
                                            </button>
                                        </div>
                                        <input type="text" name="cantidad[<?= $id ?>]" class="form-control form-control-sm bg-secondary border-0 text-center" value="<?= $linea['cantidad'] ?>"
                                               inputmode="numeric" title="Quedan <?= (int) $producto['existencias'] ?> unidades">
                                        <div class="input-group-btn">
                                            <button class="btn btn-sm btn-primary btn-plus" type="button">
                                                <i class="fa fa-plus"></i>
                                            </button>
                                        </div>
                                    </div>
                                </td>
                                <td class="align-middle"><?= formatear_precio($linea['total']) ?></td>
                                <td class="align-middle"><button type="submit" name="quitar" value="<?= $id ?>" class="btn btn-sm btn-danger" title="Quitar del carrito"><i class="fa fa-times"></i></button></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    <div class="d-flex justify-content-between mt-3">
                        <button type="submit" class="btn btn-primary"><i class="fa fa-sync-alt mr-1"></i> Actualizar carrito</button>
                        <button type="submit" name="accion" value="vaciar" class="btn btn-outline-dark"><i class="fa fa-trash mr-1"></i> Vaciar carrito</button>
                    </div>
                </form>
            </div>
            <div class="col-lg-4">
                <h5 class="section-title position-relative text-uppercase mb-3"><span class="bg-secondary pr-3">Resumen del carrito</span></h5>
                <div class="bg-light p-30 mb-5">
                    <!-- Cupones aplicados (cada uno con su botón Quitar) -->
                    <?php foreach ($_SESSION['cupones'] ?? [] as $codigo): ?>
                        <form action="index.php?p=carrito" method="post" class="input-group mb-2">
                            <?= campo_csrf() ?>
                            <input type="hidden" name="codigo" value="<?= escapar_html($codigo) ?>">
                            <span class="form-control h-auto text-truncate">Cupón <b><?= escapar_html($codigo) ?></b> (−<?= obtener_descuento_cupon($codigo) ?> %)</span>
                            <div class="input-group-append">
                                <button type="submit" name="accion" value="quitar_cupon" class="btn btn-outline-dark">Quitar</button>
                            </div>
                        </form>
                    <?php endforeach; ?>
                    <!-- Añadir otro cupón -->
                    <form action="index.php?p=carrito" method="post" class="input-group mb-3">
                        <?= campo_csrf() ?>
                        <input type="text" name="codigo" class="form-control" placeholder="Código de descuento">
                        <div class="input-group-append">
                            <button type="submit" name="accion" value="aplicar_cupon" class="btn btn-primary">Aplicar</button>
                        </div>
                    </form>
                    <div class="border-bottom pb-2">
                        <div class="d-flex justify-content-between mb-3">
                            <h6>Subtotal</h6>
                            <h6><?= formatear_precio($importes['subtotal']) ?></h6>
                        </div>
                        <?php if ($importes['descuento'] > 0): ?>
                        <div class="d-flex justify-content-between mb-3">
                            <h6>Descuento (<?= $importes['porcentaje'] ?> %)</h6>
                            <h6>−<?= formatear_precio($importes['descuento']) ?></h6>
                        </div>
                        <?php endif; ?>
                        <div class="d-flex justify-content-between">
                            <h6 class="font-weight-medium">Envío</h6>
                            <h6 class="font-weight-medium"><?= formatear_precio($importes['envio']) ?></h6>
                        </div>
                    </div>
                    <div class="pt-2">
                        <div class="d-flex justify-content-between mt-2">
                            <h5>Total</h5>
                            <h5><?= formatear_precio($importes['total']) ?></h5>
                        </div>
                        <?php // Va unido al formulario del carrito (form="form-carrito") para guardar también las cantidades cambiadas ?>
                        <?php if (tiene_sesion_iniciada()): ?>
                            <!-- Dirección de envío (sin ella no se puede pagar) -->
                            <?php if ($direccion_envio !== ''): ?>
                                <p class="small mt-3 mb-0"><i class="fa fa-truck text-primary mr-1"></i> Se enviará a: <b><?= escapar_html($direccion_envio) ?></b>
                                    (<a href="index.php?p=mi-cuenta" class="text-primary">cambiar</a>)</p>
                            <?php else: ?>
                                <div class="alert alert-warning small mt-3 mb-0">
                                    <i class="fa fa-truck mr-1"></i> Para pagar necesitas una dirección de envío válida.
                                    <a href="index.php?p=mi-cuenta" class="alert-link">Añadirla en Mi cuenta</a>
                                </div>
                            <?php endif; ?>
                            <!-- Forma de pago (van unidas al formulario del carrito con form="form-carrito") -->
                            <h6 class="mt-3 mb-2">Forma de pago</h6>
                            <?php foreach (METODOS_PAGO as $clave => $texto): ?>
                                <?php $disponible = $clave !== 'stripe' || stripe_configurado(); ?>
                                <div class="custom-control custom-radio">
                                    <input type="radio" class="custom-control-input" id="pago-<?= $clave ?>" name="metodo_pago" value="<?= $clave ?>"
                                           form="form-carrito" <?= $clave === 'simulado' ? 'checked' : '' ?> <?= $disponible ? '' : 'disabled' ?>>
                                    <label class="custom-control-label" for="pago-<?= $clave ?>">
                                        <?= $texto ?><?= $disponible ? '' : ' <small class="text-muted">(no configurado)</small>' ?>
                                    </label>
                                </div>
                            <?php endforeach; ?>
                            <button class="btn btn-block btn-primary font-weight-bold mt-3 mb-2 py-3" type="submit" form="form-carrito" name="accion" value="finalizar">
                                <i class="fa fa-lock mr-1"></i> Confirmar pedido
                            </button>
                            <p class="small text-center mb-0">Con tarjeta pagarás en la página segura de Stripe (modo pruebas).</p>
                        <?php else: ?>
                            <button class="btn btn-block btn-primary font-weight-bold mt-3 mb-2 py-3" type="submit" form="form-carrito" name="accion" value="finalizar">
                                <i class="fa fa-sign-in-alt mr-1"></i> Inicia sesión para comprar
                            </button>
                            <p class="small text-center mb-0">Tu carrito se guardará mientras inicias sesión.</p>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
    <!-- Carrito End -->
