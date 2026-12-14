<?php

declare(strict_types=1);

namespace App\Http;

use App\Repository\AppointmentRepository;
use App\Service\BookingService;
use App\Service\CancellationService;
use Psr\Http\Message\ServerRequestInterface;
use Slim\App;
use Slim\Factory\AppFactory;
use Throwable;

final class AppBuilder
{
    public static function create(
        BookingService $booking,
        AppointmentRepository $appointments,
        CancellationService $cancellation,
    ): App {
        $app = AppFactory::create();
        $app->addBodyParsingMiddleware();
        $app->addRoutingMiddleware();

        $errorMiddleware = $app->addErrorMiddleware(false, true, true);
        $errorMiddleware->setDefaultErrorHandler(
            static function (
                ServerRequestInterface $request,
                Throwable $exception,
                bool $displayErrorDetails,
                bool $logErrors,
                bool $logErrorDetails,
            ) use ($app) {
                return Json::error(
                    $app->getResponseFactory()->createResponse(),
                    'internal server error',
                    500,
                );
            },
        );

        $app->get('/doctors/{doctorId:[0-9]+}/slots', new DoctorSlotController($booking));
        $app->post('/appointments', new AppointmentController($booking));

        $cancellationController = new CancellationController($appointments, $cancellation);
        $app->get('/appointments/cancel', [$cancellationController, 'page']);
        $app->post('/appointments/{appointmentId:[0-9]+}/cancel', [$cancellationController, 'cancel']);

        return $app;
    }
}
