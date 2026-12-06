<?php

namespace App\Http\Requests;

/**
 * Same rules as creating an entity; the unique and cycle checks ignore the
 * routed entity through {@see StoreEntityRequest::entity()}.
 */
class UpdateEntityRequest extends StoreEntityRequest {}
