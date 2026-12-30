<?php
	$conexion = new mysqli('localhost','milenio','armagedon','dbcarepharm',3306);

	if (mysqli_connect_errno()) 
	{
    	printf("La conexión con el servidor de base de datos falló: %s\n", mysqli_connect_error());
    	exit();
	}

	if(count($_POST) > 0)
	{
		//BOLETA / FACTURA
		$RUC              = trim($_POST["RUC"] ?? "");
		$TIPO             = trim($_POST["TIPO"] ?? "");
		$SERIE            = trim($_POST["SERIE"] ?? "");
		$COMPROBANTE      = trim($_POST["COMPROBANTE"] ?? "");
		
		//ARCHIVO CAB
		$tipOperacion     = $_POST["tipOperacion"] ?? "0101";
		$fecEmision       = $_POST["fecEmision"] ?? date("Y-m-d");
		$horEmision       = $_POST["horEmision"] ?? date("H:i:s");
		$fecVencimiento   = $_POST["fecVencimiento"] ?? "-";
		$codLocalEmisor   = $_POST["codLocalEmisor"] ?? "0000";
		$tipDocUsuario    = $_POST["tipDocUsuario"] ?? "";
		$numDocUsuario    = $_POST["numDocUsuario"] ?? "";
		$rznSocialUsuario = $_POST["rznSocialUsuario"] ?? "";
		$tipMoneda        = $_POST["tipMoneda"] ?? "PEN";
		$sumTotTributos   = !empty($_POST["sumTotTributos"]) ? $_POST["sumTotTributos"] : "0.00";
		//precio total
		$sumTotValVenta = 0;
		$sumPrecioVenta = 0;

		//ARCHIVO DET
		$codUnidadMedida = $_POST["codUnidadMedida"];
		$codProducto = $_POST["codProducto"];
		$codProductoSUNAT = $_POST["codProductoSUNAT"];
		$codTriIGV = $_POST["codTriIGV"];
		$mtoIgvItem = $_POST["mtoIgvItem"];
		//$mtoBaseIgvItem = $_POST["mtoBaseIgvItem"]; *
		if ($_POST['mtoIscItem'] == '')
		{
			$mtoBaseIgvItem = 0.00;
		}
		else
		{
			$mtoBaseIgvItem = $_POST["mtoIscItem"];
		}
		
		$nomTributoIgvItem = $_POST["nomTributoIgvItem"];
		$codTipTributoIgvItem = $_POST["codTipTributoIgvItem"];
		$tipAfeIGV = $_POST["tipAfeIGV"];
		$porIgvItem = $_POST["porIgvItem"];
		$codTriISC = "-";
		$mtoIscItem = $_POST["mtoIscItem"];
		$mtoBaseIscItem = 0;
		$nomTributoIscItem = $_POST["nomTributoIscItem"];
		$codTipTributoIscItem = $_POST["codTipTributoIscItem"];
		$tipSisISC = $_POST["tipSisISC"];
		$porIscItem = $_POST["porIscItem"];
		$codTriOtroItem = "-";

		$sumTotTributosItem = $_POST["sumTotTributosItem"];

		//datos por verificar
		$mtoTriOtroItem = 0;
		$mtoBaseTriOtroItem = 0;
		$nomTributoIOtroItem = '';
		$codTipTributoIOtroItem = '';
		$porTriOtroItem = '';
		// fin datos por verificar
		$sumDescTotal = 0;
		$sumOtrosCargos = 0;
		$sumTotalAnticipos = 0;

		//$mtoPrecioVentaUnitario = $mtoValorUnitario;
		//$mtoValorVentaItem = $mtoValorUnitario*$ctdUnidadItem;//$_POST["mtoValorVentaItem"];
		$mtoValorReferencialUnitario = round($_POST["mtoValorReferencialUnitario"],2);

		//ARCHVIO TRI
		$ideTributo = $_POST["ideTributo"];
		$nomTributo = $_POST["nomTributo"];
		$codTipTributo = $_POST["codTipTributo"];
		$mtoBaseImponible = 0;//$_POST["mtoBaseImponible"];
		$mtoTributo = $_POST["mtoTributo"];

		//$sell_id = $_POST["id"];

		//ARCHVIO LEY
		$codLeyenda = "1000";		

		// if ($codLeyenda == "2001")
		// {
		// 	$desLeyenda = "BIENES TRANSFERIDOS EN LA AMAZONIA REGION SELVA PARA SER CONSUMIDOS EN LA MISMA";//$_POST["desLeyenda"];
		// }
		// if ($codLeyenda == "2002")
		// {
		// 	$desLeyenda = "SERVICIOS PRESTADOS EN LA AMAZONIA REGION SELVA PARA SER CONSUMIDOS EN LA MISMA";//$_POST["desLeyenda"];
		// }	

		//if ($codLeyenda == "1000")
		//{
			// $sumImpVentaLey = $sumPrecioVenta-$sumDescTotal+$sumOtrosCargos-$sumTotalAnticipos;
			// $numLetra = NumeroLetras::convertir(number_format($sumImpVentaLey,2,'.',','));
			// $desLeyenda = $numLetra;
		//}	

		//ARCHIVO ACA
		$ctaBancoNacionDetraccion = "-";
		$codBienDetraccion = "-";
		$porDetraccion = 0;
		$mtoDetraccion = 0;
		$codPaisCliente = 'PE';
		$codUbigeoCliente = $_POST['codUbigeoCliente'];
		$desDireccionCliente = $_POST['desDireccionCliente'];
		$codPaisEntrega = "-";
		$codUbigeoEntrega = "-";
		$desDireccionEntrega = "-";
	
		$id_boleta_impresa = $conexion->insert_id;
		$TIPO_DOC = $TIPO;
		// $ID_TIPO_DOC = $COMPROBANTE;
		$ID_TIPO_DOC = $id_boleta_impresa;

		//########## CONTENIDO ARCHIVO DET === 32 ITEMS #############################
		$downloadfile2 = "../efact1.3.4/sunat_archivos/sfs/DATA/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".det";

		$filecontent2 = "";

		if(isset($_SESSION["cart"]))
		{
			$cart = $_SESSION["cart"];

			if(count($cart) > 0)
			{
				$num_succ = 0;
				$process = true;
				$errors = array();

				if($num_succ == count($cart))
				{
					$process = true;
				}

				if($process==false)
				{
					$_SESSION["errors"] = $errors;
					?>
						<script>
							window.location="./?view=sell";
						</script>
					<?php
				}

				if($process == true)
				{
					if(trim($numDocUsuario) != '')
					{
						$a = PersonData::verificar_persona($numDocUsuario, 1);

						if(is_null($a))
						{
							$person = new PersonData();

							$person->tipo_persona = 1;
							$person->numero_documento = $numDocUsuario;
							$person->name = $rznSocialUsuario;
							$person->lastname = "";
							$person->address1 = $desDireccionCliente;
							$person->ubigeo = $codUbigeoCliente;
							$person->email1 = "";

							$per = $person->add_client();

							$person_id = $per[1];
						}
						else
						{
							$person_id = $a->id;
						}
					}

					$sell = new SellData();
					$sell->user_id = $_SESSION["user_id"];
					$sell->tipo_comprobante = 1;
					$sell->serie = $SERIE;
					$sell->comprobante = $COMPROBANTE;
					$sell->total = $_POST["total"];
					$sell->discount = $_POST["discount"];
					$sell->cash = $_POST["money"];
					$sell->tipo_pago = $_POST["selTipoPago"];
					$sell->person_id = $person_id;
					//$sell->estado = $estado;
					$sell->created_at = $fecEmision.' '.$horEmision;

					if(isset($_POST["client_id"]) && $_POST["client_id"]!="")
					{
						$sell->person_id=$_POST["client_id"];
						$s = $sell->add_with_client();
					}
					else
					{
						$s = $sell->add2();
					}

					if($_POST["pagoParcial"] != 0)
					{						
						$pagpar = new SellData();
						$pagpar->id = $s[1];
						$pagpar->importepp = $_POST["pagoParcial"];
						$pagpar->addPagoParcial();
					}
										
					foreach($cart as  $c)
					{
						$op = new OperationData();
						$op->product_id = $c["product_id"];

						$product = ProductData::getById($c["product_id"]);

						$op->operation_type_id=OperationTypeData::getByName("salida")->id;
						$op->sell_id=$s[1];
						$op->descripcion = $c["descripcion"];
						$op->cu = $product->price_in;
						$op->prec_alt=$c["precio_unitario"];						
						$op->descuento = $c["descuento"];
						$op->idpaquete = $c["idpaquete"];
						$op->q = round($c["q"],2);

						if(isset($_POST["is_oficial"]))
						{
							$op->is_oficial = 1;
						}

						$add = $op->add();

						unset($_SESSION["cart"]);
						setcookie("selled","selled");
					}
				}
			}
		}

		//fin operaciones

		//if($estado == 1)
		//{
			#BASE DE DATOS TIPO DOCUMENTO - BOLETA/FACTURA
			$sql_DOC = "insert into factura (
				RUC,
				TIPO,
				SERIE,
				COMPROBANTE,
				EXTRA1
				) values (
				\"$RUC\",
				\"$TIPO\",
				\"$SERIE\",
				\"$COMPROBANTE\",
				\"$s[1]\"
			)";

			#CAPTAR TIPO DE DOCUMENTO: FACTURA y SU ID: OBTENIENDO SERIE Y NRO
			$conexion->query($sql_DOC);

			$id_factura_impresa = $conexion->insert_id;
			$TIPO_DOC = $TIPO;
			$ID_TIPO_DOC = $id_factura_impresa;

			$operations = OperationData::getAllProductsBySellId2($s[1]);

			foreach ($operations as $item)
			{
				//$product  = $item->getProduct();
                if($item->idpaquete=="X"):
				    $product  = $item->getProduct();
				else:
					$product  =$item->getPaquete();
				endif;			

				$cantidad = round($item->q,2);
				$precio_unitario = $item->prec_alt;
				$descripcion_producto = $product->name;

				$mtoValorVentaItem = round($cantidad * $precio_unitario,2);//$_POST["mtoValorVentaItem"];
				$mtoPrecioVentaUnitario = $precio_unitario;
				$mtoBaseIgvItem = $mtoValorVentaItem;

				$filecontent2 .= $codUnidadMedida.'|'.
								$cantidad.'|'.
								$codProducto."|".
								$codProductoSUNAT."|".
								$descripcion_producto.'|'.
								$precio_unitario.'|'.
								$sumTotTributosItem.'|'.
								$codTriIGV.'|'.
								$mtoIgvItem.'|'.
								$mtoBaseIgvItem.'|'.
								$nomTributoIgvItem.'|'.
								$codTipTributoIgvItem.'|'.
								$tipAfeIGV.'|'.
								$porIgvItem.'|'.
								$codTriISC.'|'.
								$mtoIscItem."|".
								$mtoBaseIscItem."|".
								$nomTributoIscItem."|".
								$codTipTributoIscItem."|".
								$tipSisISC."|".
								$porIscItem."|".
								$codTriOtroItem."|".
								$mtoTriOtroItem."|".
								$mtoBaseTriOtroItem."|".
								$nomTributoIOtroItem."|".
								$codTipTributoIOtroItem."|".
								$porTriOtroItem."|-||||||".
								$mtoPrecioVentaUnitario."|".
								$mtoValorVentaItem."|".
								$mtoValorReferencialUnitario."|".PHP_EOL;

				#BASE DE DATOS ARCHIVO .DET
								
				$sql_DET = "insert into det (
				  TIPO_DOC,
				  ID_TIPO_DOC,
				  codUnidadMedida,
				  ctdUnidadItem,
				  codProducto,
				  codProductoSUNAT,
				  desItem,
				  mtoValorUnitario,
				  sumTotTributosItem,
				  codTriIGV,
				  mtoIgvItem,
				  mtoBaseIgvItem,
				  nomTributoIgvItem,
				  codTipTributoIgvItem,
				  tipAfeIGV,
				  porIgvItem,
				  codTriISC,
				  mtoIscItem,
				  mtoBaseIscItem,
				  nomTributoIscItem,
				  codTipTributoIscItem,
				  tipSisISC,
				  porIscItem,
				  codTriOtroItem,
				  mtoTriOtroItem,
				  mtoBaseTriOtroItem,
				  nomTributoIOtroItem,
				  codTipTributoIOtroItem,
				  porTriOtroItem,
				  mtoPrecioVentaUnitario,
				  mtoValorVentaItem,
				  mtoValorReferencialUnitario
				) values (
				  \"$TIPO_DOC\",
				  \"$ID_TIPO_DOC\",
				  '".$codUnidadMedida."',
				  '".$cantidad."',
				  \"$codProducto\",
				  \"$codProductoSUNAT\",
				  '".$descripcion_producto."',
				  '".$precio_unitario."',
				  \"$sumTotTributosItem\",
				  \"$codTriIGV\",
				  \"$mtoIgvItem\",
				  \"$mtoBaseIgvItem\",
				  \"$nomTributoIgvItem\",
				  \"$codTipTributoIgvItem\",
				  \"$tipAfeIGV\",
				  \"$porIgvItem\",
				  \"$codTriISC\",
				  \"$mtoIscItem\",
				  \"$mtoBaseIscItem\",
				  \"$nomTributoIscItem\",
				  \"$codTipTributoIscItem\",
				  \"$tipSisISC\",
				  \"$porIscItem\",
				  \"$codTriOtroItem\",
				  \"$mtoTriOtroItem\",
				  \"$mtoBaseTriOtroItem\",
				  \"$nomTributoIOtroItem\",
				  \"$codTipTributoIOtroItem\",
				  \"$porTriOtroItem\",
				  \"$mtoPrecioVentaUnitario\",
				  \"$mtoValorVentaItem\",
				  \"$mtoValorReferencialUnitario\"
				)";

				$conexion->query($sql_DET);

				$sumTotValVenta = round($cantidad*$precio_unitario + $sumTotValVenta,2);
				$sumPrecioVenta = round($sumTotValVenta+$sumTotTributos,2);//$_POST["sumPrecioVenta"]; UNID * PREC. UNIT
			}

			$mtoBaseImponible = $sumTotValVenta;

			$sumDescTotal = $_POST["sumDescTotal"] ?? "0.00";
			$sumOtrosCargos = $_POST["sumOtrosCargos"] ?? "0.00";
			$sumTotalAnticipos = $_POST["sumTotalAnticipos"] ?? "0.00";
			$sumImpVenta = $sumPrecioVenta-$sumDescTotal+$sumOtrosCargos-$sumTotalAnticipos;//$_POST["sumImpVenta"];  UNID * PREC. UNIT
			$ublVersionId = $_POST["ublVersionId"];
			$customizationId = $_POST["customizationId"];

			$numLetra = NumeroLetras::convertir(number_format($sumImpVenta,2,'.',','));
			$desLeyenda = $numLetra;

			#BASE DE DATOS ARCHIVO .CAB
			$sql_CAB = "insert into cab (
				  TIPO_DOC,
				  ID_TIPO_DOC,
				  tipOperacion,
				  fecEmision,
				  horEmision,
				  fecVencimiento,
				  codLocalEmisor,
				  tipDocUsuario,
				  numDocUsuario,
				  rznSocialUsuario,
				  tipMoneda,
				  sumTotTributos,
				  sumTotValVenta,
				  sumPrecioVenta,
				  sumDescTotal,
				  sumOtrosCargos,
				  sumTotalAnticipos,
				  sumImpVenta,
				  ublVersionId,
				  customizationId
				) values (
				  \"$TIPO_DOC\",
				  \"$ID_TIPO_DOC\",
				  \"$tipOperacion\",
				  \"$fecEmision\",
				  \"$horEmision\",
				  \"$fecVencimiento\",
				  \"$codLocalEmisor\",
				  \"$tipDocUsuario\",
				  \"$numDocUsuario\",
				  \"$rznSocialUsuario\",
				  \"$tipMoneda\",
				  \"$sumTotTributos\",
				  \"$sumTotValVenta\",
				  \"$sumPrecioVenta\",
				  \"$sumDescTotal\",
				  \"$sumOtrosCargos\",
				  \"$sumTotalAnticipos\",
				  \"$sumImpVenta\",
				  \"$ublVersionId\",
				  \"$customizationId\"
				)";

			$conexion->query($sql_CAB);

			#BASE DE DATOS ARCHIVO .TRI
			$sql_TRI = "insert into tri (
				TIPO_DOC,
			  	ID_TIPO_DOC,
				ideTributo,
				nomTributo,
				codTipTributo,
				mtoBaseImponible,
				mtoTributo
				) values (
				\"$TIPO_DOC\",
				\"$ID_TIPO_DOC\",
				\"$ideTributo\",
				\"$nomTributo\",
				\"$codTipTributo\",
				\"$mtoBaseImponible\",
				\"$mtoTributo\"
				)";

			$conexion->query($sql_TRI);

			#BASE DE DATOS ARCHIVO .ACA
			$sql_ACA = "insert into aca (
				TIPO_DOC,
			  	ID_TIPO_DOC,
				ctaBancoNacionDetraccion,
				codBienDetraccion,
				porDetraccion,
				mtoDetraccion,
				codPaisCliente,
				codUbigeoCliente,
				desDireccionCliente,
				codPaisEntrega,
				codUbigeoEntrega,
				desDireccionEntrega
				) values (
				\"$TIPO_DOC\",
				\"$ID_TIPO_DOC\",
				\"$ctaBancoNacionDetraccion\",
				\"$codBienDetraccion\",
				\"$porDetraccion\",
				\"$mtoDetraccion\",
				\"$codPaisCliente\",
				\"$codUbigeoCliente\",
				\"$desDireccionCliente\",
				\"$codPaisEntrega\",
				\"$codUbigeoEntrega\",
				\"$desDireccionEntrega\"
				)";

			$conexion->query($sql_ACA);

			#BASE DE DATOS ARCHIVO .LEY
			$sql_LEY = "insert into ley (
				  TIPO_DOC,
				  ID_TIPO_DOC,
				  codLeyenda,
				  desLeyenda
				) values (
				  \"$TIPO_DOC\",
				  \"$ID_TIPO_DOC\",
		  		  \"$codLeyenda\",
		  		  \"$desLeyenda\"
				)";

			$conexion->query($sql_LEY);

			//FIN SI EXISTE UN METODO POST "SE ESTAN RECIBIENDO DATOS"

			//########## ESCRITURA SEGURA DE ARCHIVOS PLANOS SFS #############################
			$sfsDataDir = "../efact1.3.4/sunat_archivos/sfs/DATA";
			if (!is_dir($sfsDataDir)) {
				@mkdir($sfsDataDir, 0777, true);
			}
			if (!is_dir($sfsDataDir) || !is_writable($sfsDataDir)) {
				die("Error al crear archivos planos: la carpeta $sfsDataDir no existe o no tiene permisos de escritura.");
			}

			//########## CONTENIDO ARCHIVO DET === 32 ITEMS #############################
			if (file_put_contents($downloadfile2, $filecontent2, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfile2));
			}

			//########## CONTENIDO ARCHIVO CAB === 21 ITEMS #############################
			$downloadfile = $sfsDataDir."/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".cab";

			$filecontent=
				$tipOperacion."|".
				$fecEmision."|".
				$horEmision."|".
				$fecVencimiento."|".
				$codLocalEmisor."|".
				$tipDocUsuario."|".
				$numDocUsuario."|".
				$rznSocialUsuario."|".
				$tipMoneda."|".
				$sumTotTributos."|".
				$sumTotValVenta."|".
				$sumPrecioVenta."|".
				$sumDescTotal."|".
				$sumOtrosCargos."|".
				$sumTotalAnticipos."|".
				$sumImpVenta."|".
				$ublVersionId."|".
				$customizationId."|";

			if (file_put_contents($downloadfile, $filecontent, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfile));
			}

			//########## CONTENIDO ARCHIVO TRI === 6 ITEMS #############################
			$downloadfile3 = $sfsDataDir."/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".tri";

			$filecontent3=
				$ideTributo."|".
				$nomTributo."|".
				$codTipTributo."|".
				$mtoBaseImponible."|".
				$mtoTributo."|";

			if (file_put_contents($downloadfile3, $filecontent3, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfile3));
			}

			//########## CONTENIDO ARCHIVO ACA === 10 ITEMS #############################
			$downloadfile10 = $sfsDataDir."/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".aca";

			$filecontent10 =
				$ctaBancoNacionDetraccion."|".
				$codBienDetraccion."|".
				$porDetraccion."|".
				$mtoDetraccion."||".
				$codPaisCliente."|".
				$codUbigeoCliente."|".
				$desDireccionCliente."|".
				$codPaisEntrega."|".
				$codUbigeoEntrega."|".
				$desDireccionEntrega."|";

			if (file_put_contents($downloadfile10, $filecontent10, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfile10));
			}

			//########## CONTENIDO ARCHIVO LEY === 2 ITEMS #############################
			$downloadfile4 = $sfsDataDir."/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".ley";

			$filecontent4 = $codLeyenda."|".$desLeyenda."|";

			if (file_put_contents($downloadfile4, $filecontent4, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfile4));
			}

			//########## CONTENIDO ARCHIVO PAG === #############################
			$downloadfilepag = $sfsDataDir."/".$RUC."-".$TIPO."-".$SERIE."-".$COMPROBANTE.".pag";

			$filecontentpag = "CONTADO|0|-|";

			if (file_put_contents($downloadfilepag, $filecontentpag, LOCK_EX) === false) {
				die("Error al crear archivo plano: " . basename($downloadfilepag));
			}

			print "<script>window.location='./?view=onesell&id=$s[1]&tipodoc=1';</script>";
		//}		
	}	
 ?>