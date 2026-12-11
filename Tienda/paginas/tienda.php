<?php
/*
  TIENDA (index.php?p=tienda) y REBAJADOS (index.php?p=rebajados).
  Filtros por la URL: &categoria=3 (una categoría) y &q=texto (el buscador).
  Además: &orden=precio_asc (ver ORDENES_PRODUCTOS en funciones.php) y &pag=2 (paginación).
*/
const PRODUCTOS_POR_PAGINA = 9;
$solo_rebajados = ($pagina === 'rebajados');
$categorias = obtener_categorias();

// Categoría elegida (si en la URL viene una que existe)
$categoria_id = (int) ($_GET['categoria'] ?? 0);
$categoria_actual = null;
foreach ($categorias as $categoria) {
    if ($categoria['id'] == $categoria_id) {
        $categoria_actual = $categoria;
    }
}

// Ordenación: solo se acepta una de las de la lista; si no, "novedades"
$orden = isset(ORDENES_PRODUCTOS[$_GET['orden'] ?? '']) ? $_GET['orden'] : 'novedades';

$productos = obtener_productos(rebajados: $solo_rebajados, busqueda: $busqueda,
                               categoria: $categoria_actual ? $categoria_id : null, orden: $orden);

// Paginación: se cuentan todos los resultados y se enseñan los de la página pedida
$total_resultados = count($productos);
$total_paginas = max(1, (int) ceil($total_resultados / PRODUCTOS_POR_PAGINA));
$pagina_actual = min(max(1, (int) ($_GET['pag'] ?? 1)), $total_paginas); // entre 1 y la última
$productos = array_slice($productos, ($pagina_actual - 1) * PRODUCTOS_POR_PAGINA, PRODUCTOS_POR_PAGINA);

/** Enlace a esta misma lista cambiando algún parámetro (por ejemplo la página). */
function enlace_tienda(array $cambios): string
{
    return 'index.php?' . http_build_query(array_merge($_GET, $cambios));
}
$total_todos = count(obtener_productos());
$total_rebajados = count(obtener_productos(rebajados: true));

$nombre_seccion = $categoria_actual['nombre'] ?? ($solo_rebajados ? 'Rebajados' : 'Productos');
$anuncio_lateral = obtener_anuncios_aprobados(1)[0] ?? null; // un anuncio al azar para la barra lateral

mostrar_migas_de_pan([
    'Inicio' => 'index.php',
    'Tienda' => 'index.php?p=tienda',
    $nombre_seccion => null,
]);
?>
    <!-- Shop Start -->
    <div class="container-fluid">
        <div class="row px-xl-5">
            <!-- Shop Sidebar Start -->
            <div class="col-lg-3 col-md-4">
                <h5 class="section-title position-relative text-uppercase mb-3"><span class="bg-secondary pr-3">Secciones</span></h5>
                <div class="bg-light p-4 mb-30">
                    <a href="index.php?p=tienda" class="d-flex align-items-center justify-content-between mb-3 text-decoration-none <?= $solo_rebajados || $categoria_actual ? 'text-body' : 'text-primary font-weight-bold' ?>">
                        <span>Todos los productos</span>
                        <span class="badge border font-weight-normal"><?= $total_todos ?></span>
                    </a>
                    <a href="index.php?p=rebajados" class="d-flex align-items-center justify-content-between text-decoration-none <?= $solo_rebajados ? 'text-primary font-weight-bold' : 'text-body' ?>">
                        <span>Rebajados</span>
                        <span class="badge border font-weight-normal"><?= $total_rebajados ?></span>
                    </a>
                </div>

                <h5 class="section-title position-relative text-uppercase mb-3"><span class="bg-secondary pr-3">Categorías</span></h5>
                <div class="bg-light p-4 mb-30">
                    <?php foreach ($categorias as $categoria): ?>
                        <?php $activa = $categoria_actual && (int) $categoria['id'] === $categoria_id; ?>
                        <a href="index.php?p=tienda&amp;categoria=<?= (int) $categoria['id'] ?>" class="d-flex align-items-center justify-content-between mb-3 text-decoration-none <?= $activa ? 'text-primary font-weight-bold' : 'text-body' ?>">
                            <span><?= escapar_html($categoria['nombre']) ?></span>
                            <span class="badge border font-weight-normal"><?= (int) $categoria['total'] ?></span>
                        </a>
                    <?php endforeach; ?>
                </div>

                <h5 class="section-title position-relative text-uppercase mb-3"><span class="bg-secondary pr-3">Buscar</span></h5>
                <div class="bg-light p-4 mb-30">
                    <form action="index.php" method="get">
                        <input type="hidden" name="p" value="<?= escapar_html($solo_rebajados ? 'rebajados' : 'tienda') ?>">
                        <?php if ($categoria_actual): ?>
                            <!-- Busca dentro de la categoría elegida -->
                            <input type="hidden" name="categoria" value="<?= $categoria_id ?>">
                        <?php endif; ?>
                        <div class="input-group">
                            <input type="text" name="q" class="form-control buscador-productos" placeholder="Nombre o referencia" value="<?= escapar_html($busqueda) ?>"
                                   autocomplete="off">
                            <div class="input-group-append">
                                <button type="submit" class="btn btn-primary" title="Buscar"><i class="fa fa-search"></i></button>
                            </div>
                        </div>
                    </form>
                </div>

                <?php if ($anuncio_lateral): ?>
                    <div class="mb-30">
                        <?php mostrar_anuncio($anuncio_lateral); ?>
                    </div>
                <?php endif; ?>
            </div>
            <!-- Shop Sidebar End -->


            <!-- Shop Product Start -->
            <div class="col-lg-9 col-md-8">
                <div class="row pb-3">
                    <div class="col-12 pb-1">
                        <div class="d-flex flex-wrap align-items-center justify-content-between mb-4">
                            <h5 class="m-0">
                                <?= escapar_html($nombre_seccion) ?>
                                <small class="text-muted">(<?= $total_resultados ?>)</small>
                            </h5>
                            <?php if ($busqueda !== ''): ?>
                                <div>
                                    Resultados para "<strong><?= escapar_html($busqueda) ?></strong>"
                                    <a href="index.php?p=<?= escapar_html($pagina) ?>" class="ml-2 text-primary" title="Quitar búsqueda"><i class="fa fa-times"></i></a>
                                </div>
                            <?php endif; ?>
                            <!-- Ordenar: al cambiar la lista se envía el formulario (se mantienen los filtros) -->
                            <form action="index.php" method="get" class="form-inline">
                                <?php foreach (['p' => $pagina, 'categoria' => $categoria_actual ? $categoria_id : '', 'q' => $busqueda] as $nombre => $valor): ?>
                                    <?php if ($valor !== ''): ?>
                                        <input type="hidden" name="<?= $nombre ?>" value="<?= escapar_html((string) $valor) ?>">
                                    <?php endif; ?>
                                <?php endforeach; ?>
                                <label for="orden" class="mr-2 small">Ordenar por</label>
                                <select id="orden" name="orden" class="custom-select custom-select-sm" onchange="this.form.submit()">
                                    <?php foreach (ORDENES_PRODUCTOS as $clave => [$texto]): ?>
                                        <option value="<?= $clave ?>"<?= $clave === $orden ? ' selected' : '' ?>><?= $texto ?></option>
                                    <?php endforeach; ?>
                                </select>
                                <noscript><button type="submit" class="btn btn-sm btn-primary ml-1">Ordenar</button></noscript>
                            </form>
                        </div>
                    </div>

                    <?php if (!$productos): ?>
                        <div class="col-12">
                            <div class="bg-light p-30 text-center mb-4">
                                <h1 class="text-primary"><i class="fa fa-search"></i></h1>
                                <?php if ($busqueda !== ''): ?>
                                    <h5 class="mb-2">No hemos encontrado nada para "<?= escapar_html($busqueda) ?>"</h5>
                                    <p class="mb-3">Prueba con otra palabra o con el nombre de una categoría.</p>
                                <?php else: ?>
                                    <h5 class="mb-3">No hay productos que mostrar</h5>
                                <?php endif; ?>
                                <a class="btn btn-primary" href="index.php?p=tienda">Ver todos los productos</a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <?php foreach ($productos as $producto): ?>
                        <div class="col-lg-4 col-md-6 col-sm-6 pb-1">
                            <?php mostrar_tarjeta_producto($producto); ?>
                        </div>
                    <?php endforeach; ?>

                    <?php if ($total_paginas > 1): ?>
                    <!-- Paginación -->
                    <div class="col-12">
                        <nav aria-label="Páginas de productos">
                            <ul class="pagination justify-content-center">
                                <li class="page-item<?= $pagina_actual === 1 ? ' disabled' : '' ?>">
                                    <a class="page-link" href="<?= escapar_html(enlace_tienda(['pag' => $pagina_actual - 1])) ?>">Anterior</a>
                                </li>
                                <?php for ($i = 1; $i <= $total_paginas; $i++): ?>
                                    <li class="page-item<?= $i === $pagina_actual ? ' active' : '' ?>">
                                        <a class="page-link" href="<?= escapar_html(enlace_tienda(['pag' => $i])) ?>"><?= $i ?></a>
                                    </li>
                                <?php endfor; ?>
                                <li class="page-item<?= $pagina_actual === $total_paginas ? ' disabled' : '' ?>">
                                    <a class="page-link" href="<?= escapar_html(enlace_tienda(['pag' => $pagina_actual + 1])) ?>">Siguiente</a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
            <!-- Shop Product End -->
        </div>
    </div>
    <!-- Shop End -->
