<?php

namespace App\Http\Requests;

/**
 * Same rules as creating a level; the unique name check ignores the routed level.
 */
class UpdateEntityLevelRequest extends StoreEntityLevelRequest {}
