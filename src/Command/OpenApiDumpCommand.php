<?php

declare(strict_types=1);

namespace App\Command;

use App\OpenApi\OpenApiGenerator;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * Regenera public/swagger.yaml desde config/openapi/base.yaml y config/serializer/*.yml.
 */
class OpenApiDumpCommand extends Command
{
    protected static $defaultName = 'app:openapi:dump';
    protected static $defaultDescription = 'Genera public/swagger.yaml (paths de config/openapi y schemas del mapeo JMS)';

    /**
     * @var OpenApiGenerator
     */
    private $generator;

    /**
     * @var string
     */
    private $outputFile;

    public function __construct(OpenApiGenerator $generator, string $outputFile)
    {
        parent::__construct();
        $this->generator = $generator;
        $this->outputFile = $outputFile;
    }

    protected function configure(): void
    {
        $this->addOption('stdout', null, InputOption::VALUE_NONE, 'Imprime la especificación en lugar de escribir el archivo');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $yaml = $this->generator->dump();

        if ($input->getOption('stdout')) {
            $output->write($yaml);

            return Command::SUCCESS;
        }

        file_put_contents($this->outputFile, $yaml);
        $output->writeln(sprintf('<info>Especificación generada en %s</info>', $this->outputFile));

        return Command::SUCCESS;
    }
}
