<?php

namespace Webkul\MasterDataManagement\Importers\Product;

use Webkul\DataTransfer\Helpers\Importers\Product\Importer as ProductImporter;

/**
 * Static analysis only, never autoloaded: at runtime the service provider aliases this name to the product importer
 * the installation binds (core, or the DAM / measurement subclass).
 */
class ReferenceImporterBase extends ProductImporter {}
