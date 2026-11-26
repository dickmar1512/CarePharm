<?php

#[AllowDynamicProperties]
class ResumenBoletaData
{
    public static $sfsBaseDir = '../efact1.3.4';

    public static function getListaSituacion()
    {
        return [
            "01" => "Por Generar XML",
            "02" => "XML Generado",
            "03" => "Enviado y Aceptado SUNAT",
            "04" => "Enviado y Aceptado SUNAT con Obs.",
            "05" => "Rechazado por SUNAT",
            "06" => "Con Errores",
            "07" => "Por Validar XML",
            "08" => "Enviado a SUNAT Por Procesar",
            "09" => "Enviado a SUNAT Procesando",
            "10" => "Rechazado por SUNAT",
            "11" => "Enviado y Aceptado SUNAT",
            "12" => "Enviado y Aceptado SUNAT con Obs."
        ];
    }

    public static function getNombreSituacion($codigo)
    {
        $lista = self::getListaSituacion();
        return isset($lista[$codigo]) ? $lista[$codigo] : 'Sin registro en SFS';
    }

    public static function esAceptado($codigo)
    {
        return in_array((string)$codigo, ["03", "04", "11", "12"], true);
    }

    public static function esEnviadoSunat($codigo)
    {
        return in_array((string)$codigo, ["03", "04", "08", "09", "11", "12"], true);
    }

    public static function ensureTables()
    {
        static $checked = false;
        if ($checked) {
            return;
        }
        $con = Database::getCon();
        $chk1 = $con->query("SHOW TABLES LIKE 'resumen_boleta'");
        $chk2 = $con->query("SHOW TABLES LIKE 'resumen_boleta_detalle'");
        if ($chk1 && $chk1->num_rows > 0 && $chk2 && $chk2->num_rows > 0) {
            $checked = true;
            return;
        }
        $sql1 = "CREATE TABLE IF NOT EXISTS `resumen_boleta` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `ruc` VARCHAR(15) NOT NULL,
            `identificador` VARCHAR(30) NOT NULL,
            `num_docu` VARCHAR(25) NOT NULL,
            `nom_arch` VARCHAR(60) NOT NULL,
            `fecha_emision` DATE NOT NULL,
            `fecha_resumen` DATE NOT NULL,
            `correlativo` INT(11) NOT NULL,
            `total_boletas` INT(11) NOT NULL DEFAULT 0,
            `total_importe` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            `user_id` INT(11) DEFAULT NULL,
            `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uk_resumen_identificador` (`identificador`),
            KEY `idx_resumen_fecha_emision` (`fecha_emision`),
            KEY `idx_resumen_fecha_resumen` (`fecha_resumen`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $con->query($sql1);

        $sql2 = "CREATE TABLE IF NOT EXISTS `resumen_boleta_detalle` (
            `id` INT(11) NOT NULL AUTO_INCREMENT,
            `resumen_id` INT(11) NOT NULL,
            `boleta_id` INT(11) NOT NULL,
            `sell_id` INT(11) DEFAULT NULL,
            `tipo_doc` VARCHAR(2) NOT NULL DEFAULT '03',
            `serie` VARCHAR(10) NOT NULL,
            `comprobante` VARCHAR(15) NOT NULL,
            `tip_estado` VARCHAR(2) NOT NULL DEFAULT '1',
            `importe` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
            PRIMARY KEY (`id`),
            KEY `idx_rbd_resumen` (`resumen_id`),
            KEY `idx_rbd_boleta` (`boleta_id`),
            KEY `idx_rbd_comp` (`serie`, `comprobante`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4";
        $con->query($sql2);
    }

    public static function openSfsSqlite()
    {
        $dbPath = self::$sfsBaseDir . '/bd/BDFacturador.db';
        if (file_exists($dbPath) && class_exists('SQLite3')) {
            try {
                return new SQLite3($dbPath, SQLITE3_OPEN_READONLY);
            } catch (Exception $e) {
                error_log("Error SQLite SFS: " . $e->getMessage());
            }
        }
        return null;
    }

    /**
     * Obtiene el siguiente correlativo (entero >= 1) para la fecha de resumen (YYYY-MM-DD),
     * verificando MySQL, BDFacturador.db y las carpetas de SFS para evitar colisiones.
     */
    public static function getNextCorrelativo($ruc, $fechaResumen)
    {
        self::ensureTables();
        $con = Database::getCon();
        $fechaCompacta = str_replace('-', '', $fechaResumen); // YYYYMMDD
        $maxCorr = 0;

        // 1. Verificar en MySQL
        $stmt = $con->prepare("SELECT MAX(correlativo) AS max_c FROM resumen_boleta WHERE fecha_resumen = ?");
        if ($stmt) {
            $stmt->bind_param("s", $fechaResumen);
            $stmt->execute();
            $res = $stmt->get_result();
            if ($row = $res->fetch_assoc()) {
                $maxCorr = max($maxCorr, intval($row['max_c']));
            }
            $stmt->close();
        }

        // 2. Verificar en BDFacturador.db (TIP_DOCU='RC' y NUM_DOCU LIKE 'RC-YYYYMMDD-%' o 'YYYYMMDD-%')
        $sqlite = self::openSfsSqlite();
        if ($sqlite) {
            $like1 = $sqlite->escapeString('RC-' . $fechaCompacta . '-%');
            $like2 = $sqlite->escapeString($fechaCompacta . '-%');
            $res = $sqlite->query("SELECT NUM_DOCU FROM DOCUMENTO WHERE TIP_DOCU = 'RC' AND (NUM_DOCU LIKE '$like1' OR NUM_DOCU LIKE '$like2')");
            if ($res) {
                while ($row = $res->fetchArray(SQLITE3_ASSOC)) {
                    $parts = explode('-', $row['NUM_DOCU']);
                    if (count($parts) >= 2) {
                        $maxCorr = max($maxCorr, intval(end($parts)));
                    }
                }
            }
            $sqlite->close();
        }

        // 3. Verificar en carpetas de archivos de SFS
        $dirs = [
            self::$sfsBaseDir . '/sunat_archivos/sfs/DATA',
            self::$sfsBaseDir . '/sunat_archivos/sfs/FIRMA',
            self::$sfsBaseDir . '/sunat_archivos/sfs/ENVIO',
            self::$sfsBaseDir . '/sunat_archivos/sfs/RPTA',
            self::$sfsBaseDir . '/data_ori'
        ];
        $pattern = '/' . preg_quote($ruc . '-RC-' . $fechaCompacta . '-', '/') . '(\d+)/i';
        foreach ($dirs as $dir) {
            if (!is_dir($dir)) continue;
            $files = glob($dir . '/*-RC-' . $fechaCompacta . '-*');
            if ($files) {
                foreach ($files as $f) {
                    if (preg_match($pattern, basename($f), $m)) {
                        $maxCorr = max($maxCorr, intval($m[1]));
                    }
                }
            }
        }

        return $maxCorr + 1;
    }

    /**
     * Busca un documento RC en BDFacturador.db tolerando NUM_DOCU con o sin prefijo 'RC-' y NOM_ARCH.
     */
    public static function findSfsResumenDoc($sqlite, $identificador, $numDocu = '', $nomArch = '')
    {
        if (!$sqlite) return null;
        $conds = [];
        if ($identificador !== '') {
            $conds[] = "NUM_DOCU = '" . $sqlite->escapeString($identificador) . "'";
        }
        if ($numDocu !== '' && $numDocu !== $identificador) {
            $conds[] = "NUM_DOCU = '" . $sqlite->escapeString($numDocu) . "'";
        }
        if ($nomArch !== '') {
            $conds[] = "NOM_ARCH = '" . $sqlite->escapeString($nomArch) . "'";
        }
        if (empty($conds)) return null;
        $q = $sqlite->query("SELECT * FROM DOCUMENTO WHERE TIP_DOCU = 'RC' AND (" . implode(' OR ', $conds) . ") LIMIT 1");
        if ($q && ($doc = $q->fetchArray(SQLITE3_ASSOC))) {
            return $doc;
        }
        return null;
    }

    /**
     * Obtiene boletas de una fecha de emisión con su estado SFS y último resumen asociado.
     */
    public static function getBoletasPorFecha($fechaEmision)
    {
        self::ensureTables();
        $con = Database::getCon();

        $stmt = $con->prepare(
            "SELECT bol.id AS boleta_id, bol.RUC, bol.TIPO, bol.SERIE, bol.COMPROBANTE, bol.EXTRA1 AS sell_id,
                    cab.fecEmision, cab.horEmision, cab.tipDocUsuario, cab.numDocUsuario, cab.rznSocialUsuario,
                    cab.tipMoneda, cab.sumTotTributos, cab.sumTotValVenta, cab.sumPrecioVenta,
                    cab.sumDescTotal, cab.sumOtrosCargos, cab.sumImpVenta,
                    s.estado AS sell_estado, s.total AS sell_total
             FROM cab
             INNER JOIN boleta bol ON cab.ID_TIPO_DOC = bol.id
             LEFT JOIN sell s ON s.id = bol.EXTRA1
             WHERE cab.TIPO_DOC = 3 AND cab.fecEmision = ?
             ORDER BY bol.SERIE ASC, bol.COMPROBANTE ASC"
        );
        $stmt->bind_param("s", $fechaEmision);
        $stmt->execute();
        $res = $stmt->get_result();

        $boletas = [];
        while ($row = $res->fetch_assoc()) {
            $boletas[] = $row;
        }
        $stmt->close();

        // Mapear último resumen enviado por cada boleta_id
        $resumenesPorBoleta = [];
        if (!empty($boletas)) {
            $ids = array_map(function ($b) { return intval($b['boleta_id']); }, $boletas);
            $idList = implode(',', $ids);
            $qRes = $con->query(
                "SELECT d.boleta_id, d.tip_estado, r.identificador, r.num_docu, r.nom_arch, r.fecha_resumen, r.created_at
                 FROM resumen_boleta_detalle d
                 INNER JOIN resumen_boleta r ON r.id = d.resumen_id
                 WHERE d.boleta_id IN ($idList)
                 ORDER BY r.id DESC"
            );
            if ($qRes) {
                while ($rr = $qRes->fetch_assoc()) {
                    $bid = intval($rr['boleta_id']);
                    if (!isset($resumenesPorBoleta[$bid])) {
                        $resumenesPorBoleta[$bid] = $rr;
                    }
                }
            }
        }

        // Consultar estados en SQLite SFS
        $sqlite = self::openSfsSqlite();
        foreach ($boletas as &$b) {
            $numDoc = $b['SERIE'] . '-' . $b['COMPROBANTE'];
            $b['comprobante_completo'] = $numDoc;
            $b['ind_situ'] = '';
            $b['estado_sfs'] = 'Sin registro en SFS';
            $b['des_obse'] = '';
            $b['fec_envi'] = '-';

            if ($sqlite) {
                $esc = $sqlite->escapeString($numDoc);
                $q = $sqlite->query("SELECT IND_SITU, DES_OBSE, FEC_ENVI, NOM_ARCH FROM DOCUMENTO WHERE TIP_DOCU = '03' AND NUM_DOCU = '$esc' LIMIT 1");
                if ($q && ($doc = $q->fetchArray(SQLITE3_ASSOC))) {
                    $b['ind_situ'] = $doc['IND_SITU'] ?? '';
                    $b['estado_sfs'] = self::getNombreSituacion($b['ind_situ']);
                    $b['des_obse'] = trim((string)($doc['DES_OBSE'] ?? ''));
                    $b['fec_envi'] = !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : '-';
                }
            }

            // Verificar si tiene nota de crédito
            $nota = Not_1_2Data::getByIdComprobado($numDoc);
            $b['nota_credito'] = ($nota && $nota->TIPO_DOC == 7) ? ($nota->SERIE . '-' . $nota->COMPROBANTE) : '';

            // Verificar último resumen diario asociado
            $bid = intval($b['boleta_id']);
            $b['resumen_id_doc'] = '';
            $b['resumen_estado_sfs'] = '';
            $b['resumen_ind_situ'] = '';
            $b['resumen_tip_estado'] = '';
            if (isset($resumenesPorBoleta[$bid])) {
                $rb = $resumenesPorBoleta[$bid];
                $b['resumen_id_doc'] = $rb['identificador'];
                $b['resumen_tip_estado'] = $rb['tip_estado'];
                if ($sqlite) {
                    $docRc = self::findSfsResumenDoc($sqlite, $rb['identificador'], $rb['num_docu'], $rb['nom_arch']);
                    if ($docRc) {
                        $b['resumen_ind_situ'] = $docRc['IND_SITU'] ?? '';
                        $b['resumen_estado_sfs'] = self::getNombreSituacion($b['resumen_ind_situ']);
                    } else {
                        $b['resumen_estado_sfs'] = 'Pendiente en SFS';
                    }
                }
            }

            $enviadoIndiv = self::esEnviadoSunat($b['ind_situ']);
            $enviadoRc    = self::esEnviadoSunat($b['resumen_ind_situ']);
            $b['ya_enviado_sunat'] = ($enviadoIndiv || $enviadoRc);
            $b['motivo_bloqueo'] = $enviadoIndiv
                ? ('Ya fue enviada a SUNAT de manera individual (' . $b['estado_sfs'] . ')')
                : ($enviadoRc ? ('Ya fue enviada a SUNAT mediante ' . $b['resumen_id_doc'] . ' (' . $b['resumen_estado_sfs'] . ')') : '');
            $b['pendiente_envio'] = !$b['ya_enviado_sunat'];
        }
        unset($b);

        if ($sqlite) {
            $sqlite->close();
        }

        return $boletas;
    }

    /**
     * Genera los archivos planos .rdi (23 columnas) y .trd (6 columnas) para SFS 1.3.4.4
     * y registra el resumen en MySQL.
     *
     * @param array $items Arreglo de ['boleta_id' => int, 'tip_estado' => '1'|'2'|'3']
     * @param int   $userId
     * @return array
     */
    public static function generarArchivosResumen(array $items, $userId = 0)
    {
        self::ensureTables();

        if (empty($items)) {
            throw new Exception("Debe seleccionar al menos una boleta para generar el Resumen Diario.");
        }
        if (count($items) > 500) {
            throw new Exception("SUNAT permite un máximo de 500 comprobantes por Resumen Diario.");
        }

        $con = Database::getCon();
        $empresa = EmpresaData::getDatos();
        if (!$empresa || empty($empresa->Emp_Ruc)) {
            throw new Exception("No se encontraron los datos de la empresa (RUC).");
        }
        $ruc = trim($empresa->Emp_Ruc);

        // Cargar y validar cada boleta
        $registros = [];
        $fechaEmisionUnica = null;
        $totalImporte = 0.0;
        $sqliteVal = self::openSfsSqlite();

        try {
        foreach ($items as $it) {
            $boletaId = intval($it['boleta_id'] ?? 0);
            $tipEstado = trim((string)($it['tip_estado'] ?? '1'));
            if (!in_array($tipEstado, ['1', '2', '3'], true)) {
                $tipEstado = '1';
            }
            if ($boletaId <= 0) {
                continue;
            }

            $stmt = $con->prepare(
                "SELECT bol.id AS boleta_id, bol.SERIE, bol.COMPROBANTE, bol.EXTRA1 AS sell_id,
                        cab.fecEmision, cab.tipDocUsuario, cab.numDocUsuario, cab.tipMoneda,
                        cab.sumTotTributos, cab.sumTotValVenta, cab.sumPrecioVenta,
                        cab.sumOtrosCargos, cab.sumImpVenta
                 FROM boleta bol
                 INNER JOIN cab ON cab.ID_TIPO_DOC = bol.id AND cab.TIPO_DOC = 3
                 WHERE bol.id = ? LIMIT 1"
            );
            $stmt->bind_param("i", $boletaId);
            $stmt->execute();
            $row = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$row) {
                throw new Exception("No se encontró la boleta con ID $boletaId en la base de datos.");
            }

            // Validar que la boleta no haya sido ya enviada a SUNAT (individualmente o por RC)
            $numCompFull = trim($row['SERIE']) . '-' . trim($row['COMPROBANTE']);
            if ($sqliteVal) {
                $escComp = $sqliteVal->escapeString($numCompFull);
                $qInd = $sqliteVal->query("SELECT IND_SITU FROM DOCUMENTO WHERE TIP_DOCU = '03' AND NUM_DOCU = '$escComp' LIMIT 1");
                if ($qInd && ($docInd = $qInd->fetchArray(SQLITE3_ASSOC))) {
                    if (self::esEnviadoSunat($docInd['IND_SITU'] ?? '')) {
                        throw new Exception("La boleta $numCompFull ya fue enviada a SUNAT de manera individual (" . self::getNombreSituacion($docInd['IND_SITU']) . ") y no puede incluirse en el Resumen Diario.");
                    }
                }
                $ultRc = self::getUltimoResumenPorComprobante(trim($row['SERIE']), trim($row['COMPROBANTE']));
                if ($ultRc) {
                    $docRc = self::findSfsResumenDoc($sqliteVal, $ultRc['identificador'], $ultRc['num_docu'], $ultRc['nom_arch']);
                    if ($docRc && self::esEnviadoSunat($docRc['IND_SITU'] ?? '')) {
                        throw new Exception("La boleta $numCompFull ya fue enviada a SUNAT mediante {$ultRc['identificador']} (" . self::getNombreSituacion($docRc['IND_SITU']) . ") y no puede volver a enviarse.");
                    }
                }
            }

            if ($fechaEmisionUnica === null) {
                $fechaEmisionUnica = $row['fecEmision'];
            } elseif ($fechaEmisionUnica !== $row['fecEmision']) {
                throw new Exception("Todas las boletas de un Resumen Diario deben tener la misma fecha de emisión ($fechaEmisionUnica vs {$row['fecEmision']}).");
            }

            // Obtener tributos de la boleta desde tabla tri
            $stmtTri = $con->prepare("SELECT ideTributo, nomTributo, codTipTributo, mtoBaseImponible, mtoTributo FROM tri WHERE TIPO_DOC = 3 AND ID_TIPO_DOC = ?");
            $stmtTri->bind_param("i", $boletaId);
            $stmtTri->execute();
            $resTri = $stmtTri->get_result();
            $tributos = [];
            while ($t = $resTri->fetch_assoc()) {
                $tributos[] = $t;
            }
            $stmtTri->close();

            $row['tributos'] = $tributos;
            $row['tip_estado'] = $tipEstado;
            $registros[] = $row;
            $totalImporte += floatval($row['sumImpVenta'] ?: $row['sumPrecioVenta']);
        }
        } finally {
            if ($sqliteVal) {
                $sqliteVal->close();
            }
        }

        if (empty($registros)) {
            throw new Exception("No se encontraron boletas válidas para procesar.");
        }

        $fechaResumen = date('Y-m-d');
        $fechaCompacta = date('Ymd');
        $correlativo = self::getNextCorrelativo($ruc, $fechaResumen);
        $corrStr = str_pad((string)$correlativo, 3, '0', STR_PAD_LEFT);

        $identificador = 'RC-' . $fechaCompacta . '-' . $corrStr; // Ej: RC-20261125-001 (cbc:ID en XML y NUM_DOCU en SFS)
        $numDocu = $identificador;
        $nomArch = $ruc . '-' . $identificador;                    // Ej: 10432470330-RC-20261125-001

        $rdiLines = [];
        $trdLines = [];
        $linea = 0;

        foreach ($registros as $reg) {
            $linea++;
            $totValGrabado   = 0.0;
            $totValExonerado = 0.0;
            $totValInafecto  = 0.0;
            $totValExportado = 0.0;
            $totValGratuito  = 0.0;

            $baseIgv = 0.0;
            $mtoIgv  = 0.0;
            $otrosTributosTrd = [];

            foreach ($reg['tributos'] as $t) {
                $ide  = trim((string)$t['ideTributo']);
                $base = floatval($t['mtoBaseImponible']);
                $mto  = floatval($t['mtoTributo']);

                switch ($ide) {
                    case '1000': // IGV (Gravado)
                        $totValGrabado += $base;
                        $baseIgv += $base;
                        $mtoIgv  += $mto;
                        break;
                    case '9997': // EXO (Exonerado)
                        $totValExonerado += $base;
                        break;
                    case '9998': // INA (Inafecto)
                        $totValInafecto += $base;
                        break;
                    case '9995': // EXP (Exportación)
                        $totValExportado += $base;
                        break;
                    case '9996': // GRA (Gratuito)
                        $totValGratuito += $base;
                        break;
                    case '2000': // ISC
                    case '9999': // OTROS
                    case '7152': // ICBPER
                        if ($mto > 0) {
                            $otrosTributosTrd[$ide] = [
                                'ide'  => $ide,
                                'nom'  => trim((string)$t['nomTributo']),
                                'cod'  => trim((string)$t['codTipTributo']),
                                'base' => ($otrosTributosTrd[$ide]['base'] ?? 0.0) + $base,
                                'mto'  => ($otrosTributosTrd[$ide]['mto'] ?? 0.0) + $mto,
                            ];
                        }
                        break;
                }
            }

            $totOtroCargo = floatval($reg['sumOtrosCargos'] ?? 0);
            $totImpCpe    = floatval($reg['sumImpVenta'] ?: $reg['sumPrecioVenta']);

            // Si no había filas en `tri`, asignar el valor de venta como exonerado o gravado según sumTotTributos
            if (empty($reg['tributos'])) {
                $valVenta = floatval($reg['sumTotValVenta'] ?: $totImpCpe);
                $totTrib  = floatval($reg['sumTotTributos'] ?? 0);
                if ($totTrib > 0) {
                    $totValGrabado = $valVenta;
                    $baseIgv = $valVenta;
                    $mtoIgv  = $totTrib;
                } else {
                    $totValExonerado = $valVenta;
                }
            }

            $tipDocUsuario = trim((string)($reg['tipDocUsuario'] ?? ''));
            $numDocUsuario = trim((string)($reg['numDocUsuario'] ?? ''));
            if ($tipDocUsuario === '') $tipDocUsuario = '-';
            if ($numDocUsuario === '') $numDocUsuario = '-';

            $moneda = trim((string)($reg['tipMoneda'] ?? 'PEN'));
            if ($moneda === '') $moneda = 'PEN';

            $idDocResumen = trim($reg['SERIE']) . '-' . trim($reg['COMPROBANTE']);

            // 23 columnas exactas requeridas por PipeResumenBoletaParser.java (indices 0..22)
            $colsRdi = [
                $fechaEmisionUnica,                        // 0: fecEmision (YYYY-MM-DD)
                $fechaResumen,                             // 1: fecResumen (YYYY-MM-DD)
                '03',                                      // 2: tipDocResumen (03 = Boleta)
                $idDocResumen,                             // 3: idDocResumen (B001-00009738)
                $tipDocUsuario,                            // 4: tipDocUsuario (1, 6, -, etc.)
                $numDocUsuario,                            // 5: numDocUsuario
                $moneda,                                   // 6: tipMoneda (PEN)
                number_format($totValGrabado, 2, '.', ''),   // 7: totValGrabado
                number_format($totValExonerado, 2, '.', ''), // 8: totValExoneado
                number_format($totValInafecto, 2, '.', ''),  // 9: totValInafecto
                number_format($totValExportado, 2, '.', ''), // 10: totValExportado
                number_format($totValGratuito, 2, '.', ''),  // 11: totValGratuito
                number_format($totOtroCargo, 2, '.', ''),    // 12: totOtroCargo
                number_format($totImpCpe, 2, '.', ''),       // 13: totImpCpe
                '',                                        // 14: tipDocModifico (vacío para 03)
                '',                                        // 15: serDocModifico (vacío para 03)
                '',                                        // 16: numDocModifico (vacío para 03)
                '',                                        // 17: tipRegPercepcion (vacío si no hay)
                '0.00',                                    // 18: porPercepcion
                '0.00',                                    // 19: monBasePercepcion
                '0.00',                                    // 20: monPercepcion
                '0.00',                                    // 21: monTotIncPercepcion
                $reg['tip_estado']                         // 22: tipEstado (1=Adicionar, 2=Modificar, 3=Anular)
            ];
            $rdiLines[] = implode('|', $colsRdi) . '|';

            // 6 columnas exactas requeridas por PipeResumenBoletaParser.java para .trd
            // Regla SUNAT 2278: SIEMPRE debe existir la línea 1000|IGV|VAT por cada línea del resumen
            $trdLines[] = implode('|', [
                $linea,
                '1000',
                'IGV',
                'VAT',
                number_format($baseIgv, 2, '.', ''),
                number_format($mtoIgv, 2, '.', '')
            ]) . '|';

            foreach ($otrosTributosTrd as $ot) {
                $trdLines[] = implode('|', [
                    $linea,
                    $ot['ide'],
                    $ot['nom'],
                    $ot['cod'],
                    number_format($ot['base'], 2, '.', ''),
                    number_format($ot['mto'], 2, '.', '')
                ]) . '|';
            }
        }

        $dataDir = self::$sfsBaseDir . '/sunat_archivos/sfs/DATA/';
        if (!is_dir($dataDir)) {
            throw new Exception("No se encontró la carpeta DATA del Facturador SUNAT ($dataDir).");
        }

        $rdiPath = $dataDir . $nomArch . '.rdi';
        $trdPath = $dataDir . $nomArch . '.trd';

        $rdiContent = implode("\r\n", $rdiLines) . "\r\n";
        $trdContent = implode("\r\n", $trdLines) . "\r\n";

        if (file_put_contents($rdiPath, $rdiContent, LOCK_EX) === false) {
            throw new Exception("No se pudo escribir el archivo $rdiPath");
        }
        if (file_put_contents($trdPath, $trdContent, LOCK_EX) === false) {
            throw new Exception("No se pudo escribir el archivo $trdPath");
        }

        // Registrar en MySQL
        $totalBoletas = count($registros);
        $uid = intval($userId);
        $stmtIns = $con->prepare(
            "INSERT INTO resumen_boleta (ruc, identificador, num_docu, nom_arch, fecha_emision, fecha_resumen, correlativo, total_boletas, total_importe, user_id, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())"
        );
        $stmtIns->bind_param(
            "ssssssiidi",
            $ruc,
            $identificador,
            $numDocu,
            $nomArch,
            $fechaEmisionUnica,
            $fechaResumen,
            $correlativo,
            $totalBoletas,
            $totalImporte,
            $uid
        );
        $stmtIns->execute();
        $resumenId = $stmtIns->insert_id;
        $stmtIns->close();

        $stmtDet = $con->prepare(
            "INSERT INTO resumen_boleta_detalle (resumen_id, boleta_id, sell_id, tipo_doc, serie, comprobante, tip_estado, importe)
             VALUES (?, ?, ?, '03', ?, ?, ?, ?)"
        );
        foreach ($registros as $reg) {
            $bid = intval($reg['boleta_id']);
            $sid = intval($reg['sell_id']);
            $imp = floatval($reg['sumImpVenta'] ?: $reg['sumPrecioVenta']);
            $stmtDet->bind_param("iiisssd", $resumenId, $bid, $sid, $reg['SERIE'], $reg['COMPROBANTE'], $reg['tip_estado'], $imp);
            $stmtDet->execute();
        }
        $stmtDet->close();

        return [
            'resumen_id'    => $resumenId,
            'ruc'           => $ruc,
            'identificador' => $identificador,
            'num_docu'      => $numDocu,
            'nom_arch'      => $nomArch,
            'fecha_emision' => $fechaEmisionUnica,
            'fecha_resumen' => $fechaResumen,
            'total_boletas' => $totalBoletas,
            'total_importe' => number_format($totalImporte, 2, '.', ''),
            'archivos'      => [$nomArch . '.rdi', $nomArch . '.trd']
        ];
    }

    /**
     * Obtiene el historial de Resúmenes Diarios (RC) combinando MySQL y BDFacturador.db.
     */
    public static function getHistorialResumenes($limit = 30)
    {
        self::ensureTables();
        $con = Database::getCon();
        $sqlite = self::openSfsSqlite();

        $historial = [];
        $vistos = [];

        $limitInt = max(1, intval($limit));
        $q = $con->query(
            "SELECT r.*, u.username,
                    GROUP_CONCAT(CONCAT(d.serie, '-', d.comprobante) ORDER BY d.id SEPARATOR ', ') AS boletas_lista
             FROM resumen_boleta r
             LEFT JOIN user u ON u.id = r.user_id
             LEFT JOIN resumen_boleta_detalle d ON d.resumen_id = r.id
             GROUP BY r.id
             ORDER BY r.id DESC
             LIMIT $limitInt"
        );

        $rutaXML = self::$sfsBaseDir . '/sunat_archivos/sfs/FIRMA';
        $rutaCDR = self::$sfsBaseDir . '/sunat_archivos/sfs/RPTA';

        if ($q) {
            while ($row = $q->fetch_assoc()) {
                $identificador = $row['identificador'];
                $numDocu = $row['num_docu'];
                $nomArch = $row['nom_arch'];

                $vistos[$identificador] = true;
                $vistos[$numDocu] = true;
                $vistos[$nomArch] = true;

                $indSitu = '';
                $desObse = '';
                $fecGene = '-';
                $fecEnvi = '-';

                if ($sqlite) {
                    $doc = self::findSfsResumenDoc($sqlite, $identificador, $numDocu, $nomArch);
                    if ($doc) {
                        $indSitu = $doc['IND_SITU'] ?? '';
                        $desObse = trim((string)($doc['DES_OBSE'] ?? ''));
                        $fecGene = !empty($doc['FEC_GENE']) ? $doc['FEC_GENE'] : '-';
                        $fecEnvi = !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : '-';
                        if (!empty($doc['NUM_DOCU'])) $vistos[$doc['NUM_DOCU']] = true;
                        if (!empty($doc['NOM_ARCH'])) {
                            $nomArch = $doc['NOM_ARCH'];
                            $vistos[$nomArch] = true;
                        }
                    }
                }

                $xmlFile = $nomArch . '.xml';
                $cdrFile = 'R' . $nomArch . '.zip';

                $historial[] = [
                    'id'            => intval($row['id']),
                    'ruc'           => $row['ruc'],
                    'identificador' => $identificador,
                    'num_docu'      => $numDocu,
                    'nom_arch'      => $nomArch,
                    'fecha_emision' => $row['fecha_emision'],
                    'fecha_resumen' => $row['fecha_resumen'],
                    'total_boletas' => intval($row['total_boletas']),
                    'total_importe' => number_format(floatval($row['total_importe']), 2, '.', ''),
                    'boletas_lista' => $row['boletas_lista'] ?? '',
                    'usuario'       => $row['username'] ?? '-',
                    'ind_situ'      => $indSitu,
                    'estado_sfs'    => $indSitu !== '' ? self::getNombreSituacion($indSitu) : 'En carpeta DATA (sin cargar en SFS)',
                    'des_obse'      => $desObse,
                    'fec_gene'      => $fecGene,
                    'fec_envi'      => $fecEnvi,
                    'xml_url'       => file_exists($rutaXML . '/' . $xmlFile) ? ($rutaXML . '/' . $xmlFile) : '',
                    'xml_name'      => $xmlFile,
                    'cdr_url'       => file_exists($rutaCDR . '/' . $cdrFile) ? ($rutaCDR . '/' . $cdrFile) : '',
                    'cdr_name'      => $cdrFile,
                    'aceptado'      => self::esAceptado($indSitu)
                ];
            }
        }

        // También agregar RCs que existan en BDFacturador.db aunque no se hayan creado desde CarePharm
        if ($sqlite) {
            $qExtra = $sqlite->query("SELECT * FROM DOCUMENTO WHERE TIP_DOCU = 'RC' ORDER BY FEC_CARG DESC LIMIT $limitInt");
            if ($qExtra) {
                while ($doc = $qExtra->fetchArray(SQLITE3_ASSOC)) {
                    $numDocu = $doc['NUM_DOCU'] ?? '';
                    $nomArch = $doc['NOM_ARCH'] ?? '';
                    if ($numDocu === '' && $nomArch === '') continue;
                    $identificador = (strpos($numDocu, 'RC-') === 0) ? $numDocu : ('RC-' . $numDocu);
                    if (isset($vistos[$numDocu]) || isset($vistos[$identificador]) || ($nomArch !== '' && isset($vistos[$nomArch]))) {
                        continue;
                    }
                    $indSitu = $doc['IND_SITU'] ?? '';
                    $xmlFile = $nomArch . '.xml';
                    $cdrFile = 'R' . $nomArch . '.zip';
                    $historial[] = [
                        'id'            => 0,
                        'ruc'           => $doc['NUM_RUC'] ?? '',
                        'identificador' => $identificador,
                        'num_docu'      => $numDocu,
                        'nom_arch'      => $nomArch,
                        'fecha_emision' => '-',
                        'fecha_resumen' => $doc['FEC_CARG'] ?? '-',
                        'total_boletas' => 0,
                        'total_importe' => '-',
                        'boletas_lista' => '(Externo SFS)',
                        'usuario'       => '-',
                        'ind_situ'      => $indSitu,
                        'estado_sfs'    => self::getNombreSituacion($indSitu),
                        'des_obse'      => trim((string)($doc['DES_OBSE'] ?? '')),
                        'fec_gene'      => !empty($doc['FEC_GENE']) ? $doc['FEC_GENE'] : '-',
                        'fec_envi'      => !empty($doc['FEC_ENVI']) ? $doc['FEC_ENVI'] : '-',
                        'xml_url'       => file_exists($rutaXML . '/' . $xmlFile) ? ($rutaXML . '/' . $xmlFile) : '',
                        'xml_name'      => $xmlFile,
                        'cdr_url'       => file_exists($rutaCDR . '/' . $cdrFile) ? ($rutaCDR . '/' . $cdrFile) : '',
                        'cdr_name'      => $cdrFile,
                        'aceptado'      => self::esAceptado($indSitu)
                    ];
                }
            }
            $sqlite->close();
        }

        return $historial;
    }

    /**
     * Busca el último Resumen Diario registrado para una serie-comprobante (usado en getSells-action.php).
     */
    public static function getUltimoResumenPorComprobante($serie, $comprobante)
    {
        $con = Database::getCon();
        // Verificar rápido si la tabla existe (para evitar error si aún no se inicializa)
        static $tableChecked = false;
        if (!$tableChecked) {
            self::ensureTables();
            $tableChecked = true;
        }
        $stmt = $con->prepare(
            "SELECT r.identificador, r.num_docu, r.nom_arch, d.tip_estado
             FROM resumen_boleta_detalle d
             INNER JOIN resumen_boleta r ON r.id = d.resumen_id
             WHERE d.serie = ? AND d.comprobante = ?
             ORDER BY r.id DESC
             LIMIT 1"
        );
        if (!$stmt) return null;
        $stmt->bind_param("ss", $serie, $comprobante);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }
}
