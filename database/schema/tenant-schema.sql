/*M!999999\- enable the sandbox mode */
/*!40103 SET @OLD_TIME_ZONE=@@TIME_ZONE */;
/*!40103 SET TIME_ZONE='+00:00' */;
/*!40014 SET @OLD_UNIQUE_CHECKS=@@UNIQUE_CHECKS, UNIQUE_CHECKS=0 */;
/*!40014 SET @OLD_FOREIGN_KEY_CHECKS=@@FOREIGN_KEY_CHECKS, FOREIGN_KEY_CHECKS=0 */;
/*!40101 SET @OLD_SQL_MODE=@@SQL_MODE, SQL_MODE='NO_AUTO_VALUE_ON_ZERO' */;
/*M!100616 SET @OLD_NOTE_VERBOSITY=@@NOTE_VERBOSITY, NOTE_VERBOSITY=0 */;
DROP TABLE IF EXISTS `codigo_destino_economicos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `codigo_destino_economicos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo` varchar(2) NOT NULL,
  `destino_economico_id` bigint(20) unsigned DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `codigo_destino_economicos_codigo_unique` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `descuentos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `descuentos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `es_nacional` tinyint(1) NOT NULL DEFAULT 0,
  `hasta` int(11) DEFAULT NULL,
  `porcentaje` int(11) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `descuentos_es_nacional_hasta_unique` (`es_nacional`,`hasta`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `destino_economicos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `destino_economicos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estado_cuentas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estado_cuentas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(255) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estatutos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estatutos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `vigencia_desde` year(4) NOT NULL,
  `vigencia_hasta` year(4) NOT NULL,
  `norma_predial` tinyint(1) NOT NULL,
  `norma_predial_tasa` int(11) NOT NULL DEFAULT 100,
  `min_predial` int(11) NOT NULL DEFAULT 0,
  `bomberil` tinyint(1) NOT NULL,
  `bomberil_predial` tinyint(1) DEFAULT NULL,
  `bomberil_tarifa` tinyint(1) DEFAULT NULL,
  `bomberil_tasa` int(11) DEFAULT NULL,
  `ambiental` tinyint(1) NOT NULL,
  `ambiental_predial` tinyint(1) DEFAULT NULL,
  `ambiental_tarifa` tinyint(1) DEFAULT NULL,
  `ambiental_tasa` int(11) DEFAULT NULL,
  `alumbrado` tinyint(1) NOT NULL,
  `alumbrado_urbano` tinyint(1) DEFAULT NULL,
  `alumbrado_rural` tinyint(1) DEFAULT NULL,
  `alumbrado_tarifa` tinyint(1) DEFAULT NULL,
  `alumbrado_tasa` int(11) DEFAULT NULL,
  `recibo_caja` int(11) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `descuento_incentivo_deuda` tinyint(1) NOT NULL DEFAULT 1,
  `min_bomberil` int(11) NOT NULL DEFAULT 0,
  `desc_intereses_bomberil` int(11) NOT NULL DEFAULT 1,
  `desc_intereses_ambiental` int(11) NOT NULL DEFAULT 1,
  `inicio_anio` int(11) NOT NULL DEFAULT 1,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `estratificacions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `estratificacions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vigencia` year(4) NOT NULL,
  `predio_tipo_id` bigint(20) unsigned NOT NULL,
  `destino_economico_id` bigint(20) unsigned NOT NULL,
  `tarifa_type` varchar(255) NOT NULL,
  `tarifa_id` bigint(20) unsigned NOT NULL,
  `tasa` decimal(8,2) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `estratificacions_tarifa_type_tarifa_id_index` (`tarifa_type`,`tarifa_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `factura_masivas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `factura_masivas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `min_deuda` int(11) NOT NULL DEFAULT 0,
  `vigencias` int(11) NOT NULL DEFAULT 0,
  `rurales` tinyint(1) NOT NULL,
  `urbanos` tinyint(1) NOT NULL,
  `last_resolucion` int(11) DEFAULT NULL,
  `processing` tinyint(1) NOT NULL DEFAULT 1,
  `path` varchar(255) DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `factura_predials`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `factura_predials` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(255) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `facturas_masivas`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `facturas_masivas` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `resolucion` int(11) NOT NULL,
  `predio_id` int(11) NOT NULL,
  `cedula_catastral` varchar(30) NOT NULL,
  `direccion` varchar(100) NOT NULL,
  `documento` varchar(30) NOT NULL,
  `nombre_propietario` varchar(100) DEFAULT NULL,
  `vigencia` int(11) NOT NULL,
  `valor_avaluo` double NOT NULL,
  `tasa_por_mil` double NOT NULL,
  `predial` double NOT NULL,
  `predial_descuento` double NOT NULL,
  `bomberil` double NOT NULL,
  `ambiental` double NOT NULL,
  `alumbrado` double NOT NULL,
  `predial_intereses` double NOT NULL,
  `predial_descuento_intereses` double NOT NULL,
  `bomberil_intereses` double NOT NULL,
  `bomberil_descuento_intereses` double NOT NULL,
  `ambiental_intereses` double NOT NULL,
  `ambiental_descuento_intereses` double NOT NULL,
  `descuento_intereses` double NOT NULL,
  `total_intereses` double NOT NULL,
  `total_liquidacion` double NOT NULL,
  `fecha_factura` date DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `interes`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `interes` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vigencia` year(4) NOT NULL,
  `mes` int(11) NOT NULL,
  `moratorio` double NOT NULL,
  `corriente` double NOT NULL DEFAULT 0,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `interes_vigencia_mes_unique` (`vigencia`,`mes`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `migrations`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `migrations` (
  `id` int(10) unsigned NOT NULL AUTO_INCREMENT,
  `migration` varchar(255) NOT NULL,
  `batch` int(11) NOT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `password_reset_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `password_reset_tokens` (
  `email` varchar(255) NOT NULL,
  `token` varchar(255) NOT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`email`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `paz_y_salvos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `paz_y_salvos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(255) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `personal_access_tokens`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `personal_access_tokens` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `tokenable_type` varchar(255) NOT NULL,
  `tokenable_id` bigint(20) unsigned NOT NULL,
  `name` varchar(255) NOT NULL,
  `token` varchar(64) NOT NULL,
  `abilities` text DEFAULT NULL,
  `last_used_at` timestamp NULL DEFAULT NULL,
  `expires_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `personal_access_tokens_token_unique` (`token`),
  KEY `personal_access_tokens_tokenable_type_tokenable_id_index` (`tokenable_type`,`tokenable_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predial_transactions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predial_transactions` (
  `uuid` uuid NOT NULL,
  `status` enum('pending','success','failed') NOT NULL DEFAULT 'pending',
  `amount` double NOT NULL DEFAULT 0,
  `factura_predial_id` bigint(20) unsigned NOT NULL,
  `payment_provider` varchar(255) DEFAULT NULL,
  `data_transaction` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data_transaction`)),
  `data_webhook` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin DEFAULT NULL CHECK (json_valid(`data_webhook`)),
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`uuid`),
  KEY `predial_transactions_factura_predial_id_foreign` (`factura_predial_id`),
  CONSTRAINT `predial_transactions_factura_predial_id_foreign` FOREIGN KEY (`factura_predial_id`) REFERENCES `factura_predials` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predio_avaluos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predio_avaluos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `predio_id` bigint(20) unsigned NOT NULL,
  `vigencia` year(4) NOT NULL,
  `pagado` tinyint(1) NOT NULL DEFAULT 0,
  `valor_avaluo` double NOT NULL,
  `tasa_por_mil` double NOT NULL DEFAULT -1,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cancelado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `predio_avaluos_predio_id_vigencia_unique` (`predio_id`,`vigencia`),
  CONSTRAINT `predio_avaluos_predio_id_foreign` FOREIGN KEY (`predio_id`) REFERENCES `predios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predio_estratos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predio_estratos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `estrato` int(11) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predio_informacions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predio_informacions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `predio_id` bigint(20) unsigned NOT NULL,
  `codigo_destino_economico_id` bigint(20) unsigned NOT NULL,
  `direccion` text NOT NULL,
  `hectareas` double NOT NULL,
  `metros_cuadrados` double NOT NULL,
  `area_construida` double NOT NULL,
  `predio_estrato_id` bigint(20) unsigned DEFAULT NULL,
  `predio_tipo_id` bigint(20) unsigned NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cancelado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `predio_informacions_predio_id_created_at_unique` (`predio_id`,`created_at`),
  KEY `predio_informacions_codigo_destino_economico_id_foreign` (`codigo_destino_economico_id`),
  KEY `predio_informacions_predio_tipo_id_foreign` (`predio_tipo_id`),
  CONSTRAINT `predio_informacions_codigo_destino_economico_id_foreign` FOREIGN KEY (`codigo_destino_economico_id`) REFERENCES `codigo_destino_economicos` (`id`),
  CONSTRAINT `predio_informacions_predio_id_foreign` FOREIGN KEY (`predio_id`) REFERENCES `predios` (`id`),
  CONSTRAINT `predio_informacions_predio_tipo_id_foreign` FOREIGN KEY (`predio_tipo_id`) REFERENCES `predio_tipos` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predio_propietarios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predio_propietarios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `predio_id` bigint(20) unsigned NOT NULL,
  `orden` int(11) NOT NULL,
  `tipo_documento` varchar(2) NOT NULL,
  `documento` varchar(30) NOT NULL,
  `nombre_propietario` tinytext NOT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cancelado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `predio_propietarios_predio_id_orden_created_at_unique` (`predio_id`,`orden`,`created_at`),
  CONSTRAINT `predio_propietarios_predio_id_foreign` FOREIGN KEY (`predio_id`) REFERENCES `predios` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predio_tipos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predio_tipos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `codigo` varchar(2) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `predio_tipos_codigo_unique` (`codigo`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `predios`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `predios` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `codigo_catastro` varchar(30) NOT NULL,
  `total` int(11) NOT NULL,
  `main_propietario` int(11) NOT NULL DEFAULT 1,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `cancelado` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `predios_codigo_catastro_unique` (`codigo_catastro`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `prescripcions`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `prescripcions` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(255) NOT NULL,
  `fecha` date NOT NULL,
  `resolucion` varchar(255) NOT NULL,
  `user_id` bigint(20) unsigned NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `factura_predial_id` bigint(20) unsigned NOT NULL,
  PRIMARY KEY (`id`),
  KEY `prescripcions_user_id_foreign` (`user_id`),
  KEY `prescripcions_factura_predial_id_foreign` (`factura_predial_id`),
  CONSTRAINT `prescripcions_factura_predial_id_foreign` FOREIGN KEY (`factura_predial_id`) REFERENCES `factura_predials` (`id`),
  CONSTRAINT `prescripcions_user_id_foreign` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `rango_avaluos`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `rango_avaluos` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `desde` double NOT NULL,
  `hasta` double NOT NULL,
  `unidad_monetaria_id` bigint(20) unsigned NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `rango_avaluos_unidad_monetaria_id_foreign` (`unidad_monetaria_id`),
  CONSTRAINT `rango_avaluos_unidad_monetaria_id_foreign` FOREIGN KEY (`unidad_monetaria_id`) REFERENCES `unidad_monetarias` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `resoluciones_igac`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `resoluciones_igac` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `ip` varchar(255) NOT NULL,
  `data` longtext CHARACTER SET utf8mb4 COLLATE utf8mb4_bin NOT NULL CHECK (json_valid(`data`)),
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `unidad_monetarias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `unidad_monetarias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `nombre` varchar(255) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `unidad_monetarias_nombre_unique` (`nombre`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `users`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `users` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `name` varchar(255) NOT NULL,
  `username` varchar(255) NOT NULL,
  `password` varchar(255) NOT NULL,
  `last_login_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  `theme` varchar(255) NOT NULL DEFAULT 'light',
  PRIMARY KEY (`id`),
  UNIQUE KEY `users_username_unique` (`username`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
DROP TABLE IF EXISTS `vigencia_unidad_monetarias`;
/*!40101 SET @saved_cs_client     = @@character_set_client */;
/*!40101 SET character_set_client = utf8 */;
CREATE TABLE `vigencia_unidad_monetarias` (
  `id` bigint(20) unsigned NOT NULL AUTO_INCREMENT,
  `vigencia` year(4) NOT NULL,
  `unidad_monetaria_id` bigint(20) unsigned NOT NULL,
  `valor` decimal(32,2) NOT NULL,
  `deleted_at` timestamp NULL DEFAULT NULL,
  `user_id` bigint(20) unsigned DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT NULL,
  `updated_at` timestamp NULL DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `vigencia_unidad_monetarias_unidad_monetaria_id_foreign` (`unidad_monetaria_id`),
  CONSTRAINT `vigencia_unidad_monetarias_unidad_monetaria_id_foreign` FOREIGN KEY (`unidad_monetaria_id`) REFERENCES `unidad_monetarias` (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
/*!40101 SET character_set_client = @saved_cs_client */;
/*!40103 SET TIME_ZONE=@OLD_TIME_ZONE */;

/*!40101 SET SQL_MODE=@OLD_SQL_MODE */;
/*!40014 SET FOREIGN_KEY_CHECKS=@OLD_FOREIGN_KEY_CHECKS */;
/*!40014 SET UNIQUE_CHECKS=@OLD_UNIQUE_CHECKS */;
/*M!100616 SET NOTE_VERBOSITY=@OLD_NOTE_VERBOSITY */;

/*M!999999\- enable the sandbox mode */
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (1,'2014_10_12_000000_create_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (2,'2014_10_12_100000_create_password_reset_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (3,'2019_12_14_000001_create_personal_access_tokens_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (4,'2023_12_05_193100_create_predio_tipos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (5,'2023_12_05_193200_create_predio_estratos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (6,'2023_12_05_193348_create_predios_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (7,'2023_12_05_193400_create_destino_economicos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (8,'2023_12_05_193500_create_codigo_destino_economicos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (9,'2023_12_05_200000_create_predio_avaluos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (10,'2023_12_05_200100_create_predio_informacions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (11,'2023_12_05_200200_create_predio_propietarios_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (12,'2023_12_18_150622_create_unidad_monetarias_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (13,'2023_12_18_150700_create_vigencia_unidad_monetarias_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (14,'2023_12_19_112523_create_estratificacions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (15,'2023_12_19_154950_create_rango_avaluos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (16,'2024_01_10_095756_create_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (17,'2024_01_12_163619_create_descuentos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (18,'2024_01_12_163856_create_interes_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (19,'2024_01_17_095758_create_estado_cuentas_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (20,'2024_01_23_103800_create_factura_predials_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (21,'2024_02_05_181258_add_norma_predial_tasa_column_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (22,'2024_02_06_134326_add_min_predial_column_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (23,'2024_02_09_113653_create_paz_y_salvos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (24,'2024_02_21_161623_add_theme_column_to_users_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (25,'2024_02_23_172815_add_descuento_incentivo_deuda_column_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (26,'2024_02_28_164520_add_user_id_column_to_estado_cuentas_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (27,'2024_02_28_164529_add_user_id_column_to_factura_predials',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (28,'2024_03_01_162439_create_factura_masivas_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (29,'2024_03_26_102158_create_prescripcions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (30,'2024_06_03_213648_add_min_bomberil_column_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (31,'2024_06_04_101920_add_desc_intereses_bomberil_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (32,'2024_06_04_101941_add_desc_intereses_ambiental_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (33,'2024_06_21_155554_create_resoluciones_igac_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (34,'2024_07_02_134614_add_inicio_anio_to_estatutos_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (35,'2024_09_18_084925_create_facturas_masivas_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (36,'2024_12_26_142230_create_predial_transactions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (37,'2024_12_30_100016_modify_user_id_column_in_prescripcions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (38,'2024_12_30_142630_add_factura_predial_column_prescripcions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (39,'2024_12_30_151336_add_columns_to_prescripcions_table',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (40,'2024_12_30_155948_update_estratificacions_exisiting_tarifa_types',1);
INSERT INTO `migrations` (`id`, `migration`, `batch`) VALUES (41,'2024_12_30_173537_add_primary_key_to_predial_transactions_table',1);
