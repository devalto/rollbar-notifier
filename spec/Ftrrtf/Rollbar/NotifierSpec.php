<?php

namespace spec\Ftrrtf\Rollbar;

use Ftrrtf\Rollbar\Transport\TransportInterface;
use Ftrrtf\Rollbar\Environment;
use Ftrrtf\Rollbar\Notifier;
use PhpSpec\ObjectBehavior;
use Prophecy\Argument;

class NotifierSpec extends ObjectBehavior
{
    /**
     * Value of error_reporting() inside "@" since PHP 8. Before PHP 8, it is 0.
     */
    const PHP_8_SILENCED = 4437;

    private $initialErrorReporting;

    function let(Environment $environment, TransportInterface $transport)
    {
        $this->initialErrorReporting = error_reporting();

        $options = array(
            'batched' => false
        );

        $this->beConstructedWith($environment, $transport, $options);
    }

    function letgo()
    {
        error_reporting($this->initialErrorReporting);
    }

    function it_is_initializable()
    {
        $this->shouldHaveType('Ftrrtf\Rollbar\Notifier');
    }

    function it_should_accept_allowed_option()
    {
        $this->setOption('batched', true);
    }

    function it_should_not_accept_invalid_option()
    {
        $this
            ->shouldThrow('Symfony\Component\OptionsResolver\Exception\InvalidOptionsException')
            ->duringSetOption('invalid_option_name', true);
    }

    function it_gets_environment(Environment $environment)
    {
        $this->getEnvironment()->shouldReturn($environment);
    }

    function it_reports_message()
    {
        $this->reportMessage('message text');
    }

    function it_reports_exception()
    {
        $exception = new \Exception('test exception');
        $this->reportException($exception);
    }

    function it_reports_php_error()
    {
        $errno = $errstr = $errfile = $errline = '';
        $this->reportPhpError($errno, $errstr, $errfile, $errline);
    }

    function it_reports_backtrace_message()
    {
        $this->reportBacktraceMessage(debug_backtrace(), 'message');
    }

    function it_should_be_use_transport_adapter_to_send_message(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldBeCalled();

        $this->reportMessage('message text');
    }

    function it_does_not_report_an_error_silenced_with_the_at_operator(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldNotBeCalled();

        $this->handleErrorsOf(function () {
            @trigger_error('silenced', E_USER_WARNING);
        });
    }

    function it_reports_an_error_that_is_not_silenced(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldBeCalledTimes(1);

        $this->handleErrorsOf(function () {
            trigger_error('not silenced', E_USER_WARNING);
        });
    }

    function it_reports_a_silenced_error_when_the_option_asks_for_it(TransportInterface $transport)
    {
        $this->setOption('report_suppressed', true);
        $transport->send(Argument::any())->shouldBeCalledTimes(1);

        $this->handleErrorsOf(function () {
            @trigger_error('silenced', E_USER_WARNING);
        });
    }

    function it_does_not_report_an_error_silenced_by_php_8(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldNotBeCalled();

        error_reporting(self::PHP_8_SILENCED);
        $this->reportPhpError(E_WARNING, 'silenced', 'file.php', 10)->shouldReturn(false);
    }

    function it_reports_a_fatal_error_that_php_8_does_not_silence(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldBeCalledTimes(1);

        error_reporting(self::PHP_8_SILENCED);
        $this->reportPhpError(E_USER_ERROR, 'fatal', 'file.php', 10);
    }

    function it_reports_a_level_excluded_from_the_php_configuration(TransportInterface $transport)
    {
        $transport->send(Argument::any())->shouldBeCalledTimes(1);

        error_reporting(E_ALL & ~E_DEPRECATED);
        $this->reportPhpError(E_DEPRECATED, 'deprecated', 'file.php', 10);
    }

    /**
     * Runs the code with a real PHP error handler that calls the notifier.
     */
    private function handleErrorsOf($code)
    {
        /** @var Notifier $notifier */
        $notifier = $this->getWrappedObject();
        set_error_handler(function ($errorLevel, $errorMessage, $errorFile, $errorLine) use ($notifier) {
            $notifier->reportPhpError($errorLevel, $errorMessage, $errorFile, $errorLine);

            return true;
        });
        $code();
        restore_error_handler();
    }
}
