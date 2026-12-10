<?php

namespace Project\One {
    use DateTime as Other;
    use Entelechy\Architect\Fixtures\Builder;
    use Entelechy\Architect\Fixtures\Builder as Alias;
    use Entelechy\Architect\Fixtures\Missing;

    throw new \RuntimeException('This fixture must not execute.');
    Alias::legacy();
    Alias::toggle();
    Alias::notInSnapshot();
    Missing::someMethod();
    new Alias;
    Builder::class;
    Builder::added();
    Other::createFromFormat('Y', '2020');
    $text = 'Alias::legacy()';
    // Alias::legacy();
    $object->legacy();
    $dynamic::legacy();
    $closure = function () {
        Alias::toggle();
    };
    Builder::toggle();
}

namespace Project\Two {
    Alias::legacy();
    use Entelechy\Architect\Fixtures\Builder as Alias;

    Alias::legacy();
    use DateTime as Different;

    Different::createFromFormat('Y', '2020');
}

namespace Entelechy\Architect\Fixtures {
    Builder::toggle();
    namespace\Builder::toggle();
    use DateTime as Builder;

    Builder::createFromFormat('Y', '2020');
}
