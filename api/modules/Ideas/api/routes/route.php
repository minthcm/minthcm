<?php

use MintHCM\Api\Middlewares\Params\ParamTypes\StringType;
use MintHCM\Modules\Ideas\api\controllers\AcceptIdea;
use MintHCM\Modules\Ideas\api\controllers\ForwardIdea;
use MintHCM\Modules\Ideas\api\controllers\RejectIdea;

$idea_body_params = array(
    "id" => array(
        "type" => StringType::class,
        "required" => true,
        "desc" => "Idea ID",
        "example" => 'guid',
    ),
    "module" => array(
        "type" => StringType::class,
        "required" => false,
        "desc" => "Module name (Ideas)",
        "example" => 'Ideas',
    ),
);

$routes = array(
    "accept" => array(
        "method" => "POST",
        "path" => "/accept",
        "class" => AcceptIdea::class,
        "desc" => "Accepts an Idea (status: accepted). Allowed for the decision maker and the author's superiors.",
        "options" => array(
            'auth' => true,
        ),
        "bodyParams" => $idea_body_params,
    ),
    "reject" => array(
        "method" => "POST",
        "path" => "/reject",
        "class" => RejectIdea::class,
        "desc" => "Rejects an Idea (status: rejected). Allowed for the decision maker and the author's superiors.",
        "options" => array(
            'auth' => true,
        ),
        "bodyParams" => $idea_body_params,
    ),
    "forward" => array(
        "method" => "POST",
        "path" => "/forward",
        "class" => ForwardIdea::class,
        "desc" => "Forwards an Idea to another decision maker.",
        "options" => array(
            'auth' => true,
        ),
        "bodyParams" => $idea_body_params + array(
            "user_id" => array(
                "type" => StringType::class,
                "required" => true,
                "desc" => "ID of the user who becomes the new decision maker",
                "example" => 'guid',
            ),
        ),
    ),
);
