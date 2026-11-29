<?php
// Isolated unit-test services: no production environment or DB connection.
require_once dirname(__DIR__, 2) . '/vendor/autoload.php';

$container = new \Illuminate\Container\Container();
\Illuminate\Container\Container::setInstance($container);
$translator = new \Illuminate\Translation\Translator(new \Illuminate\Translation\ArrayLoader(), 'en');
$container->instance(\Illuminate\Contracts\Validation\Factory::class, new \Illuminate\Validation\Factory($translator, $container));
\Illuminate\Database\Eloquent\Model::setEventDispatcher(new \Illuminate\Events\Dispatcher($container));
$container->instance(\Illuminate\Contracts\Debug\ExceptionHandler::class, new class($container) extends \Illuminate\Foundation\Exceptions\Handler {
    public function report(\Throwable $e): void
    {
        // Tests intentionally inject failures to verify recovery.
        fwrite(STDERR, '[expected test report] ' . get_class($e) . PHP_EOL);
    }
});
