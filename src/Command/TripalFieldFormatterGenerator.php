<?php

declare(strict_types=1);

namespace Drupal\tripal_devtools\Command;

use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Generates a Tripal Field Formatter.
 */
#[AsCommand(
  name: 'tripal:field-formatter',
  description: 'Generates a Tripal Formatter to be used with an existing Tripal Field.',
)]
final class TripalFieldFormatterGenerator extends Command {

  /**
   * Constructs the Tripal Field Formatter generator.
   *
   * @param \Drupal\Core\Extension\ModuleExtensionList $moduleList
   *   The module extension list.
   */
  public function __construct(
    private readonly ModuleExtensionList $moduleList,
  ) {
    parent::__construct();
  }

  /**
   * {@inheritdoc}
   */
  protected function execute(
    InputInterface $input,
    OutputInterface $output,
  ): int {

    $io = new SymfonyStyle($input, $output);
    $helper = new QuestionHelper();

    // Module machine name.
    $question = new Question('Module machine name: ');
    $question->setValidator(function ($value): string {
      $value = trim((string) $value);

      if (!preg_match('/^[a-z][a-z0-9_]*$/', $value)) {
        throw new \RuntimeException('Invalid module machine name.');
      }

      if (!$this->moduleList->exists($value)) {
        throw new \RuntimeException('Module does not exist.');
      }

      return $value;
    });

    $machine_name = $helper->ask($input, $output, $question);

    // Field Formatter ID.
    $question = new Question(
      'Field Formatter ID: ',
      $machine_name . '_example_formatter',
    );

    $question->setValidator(function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[a-z][a-z0-9_]*[a-z0-9]$/', $value)) {
        throw new \RuntimeException(
          'The value must consist of lowercase alphanumeric characters '
          . 'and underscores, start with a letter, and not end with an underscore.'
        );
      }

      return $value;
    });

    $formatter_id = $helper->ask($input, $output, $question);

    // Field Formatter Label.
    $default_label = ucwords(
      str_replace('_', ' ', $formatter_id)
    );

    $question = new Question(
      'Field Formatter Label: ',
      $default_label,
    );

    $question->setValidator(function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[a-zA-Z][a-zA-Z0-9 -]*[a-zA-Z0-9]$/', $value)) {
        throw new \RuntimeException(
          'The label must be alphanumeric and may contain spaces or hyphens.'
        );
      }

      return $value;
    });

    $formatter_label = $helper->ask($input, $output, $question);

    // Field Formatter Description.
    $question = new Question('Field Formatter Description: ');
    $formatter_description = $helper->ask($input, $output, $question);

    // Default Field Type ID.
    $default_field_id = preg_replace(
      '/_formatter$/',
      '',
      $formatter_id,
    );

    $question = new Question(
      'Default Field Type id: ',
      $default_field_id,
    );

    $question->setValidator(function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[a-z][a-z0-9_]*[a-z0-9]$/', $value)) {
        throw new \RuntimeException('Invalid Field Type ID.');
      }

      return $value;
    });

    $field_id = $helper->ask($input, $output, $question);

    // Field Formatter Class.
    $default_class = str_replace(
      ' ',
      '',
      ucwords(str_replace('_', ' ', $formatter_id)),
    );

    $question = new Question(
      'Field Formatter Class: ',
      $default_class,
    );

    $question->setValidator(function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[A-Z][a-zA-Z0-9]*$/', $value)) {
        throw new \RuntimeException('Invalid PHP class name.');
      }

      return $value;
    });

    $formatter_class = $helper->ask($input, $output, $question);

    // Locate the target module.
    $module_path = $this->moduleList->getPath($machine_name);

    $directory = $module_path . '/src/Plugin/Field/FieldFormatter';

    $filename = $directory . '/' . $formatter_class . '.php';

    // Do not overwrite existing files.
    if (file_exists($filename)) {
      $io->error("File already exists: $filename");
      return Command::FAILURE;
    }

    // Locate the generator template.
    $template_directory = dirname(__DIR__, 2) . '/templates/generator/tripal_field';

    $loader = new FilesystemLoader($template_directory);
    $twig = new Environment($loader, [
      'autoescape' => FALSE,
      'strict_variables' => TRUE,
    ]);

    // Render the existing Twig template.
    $content = $twig->render('tripal-field-formatter.twig', [
      'machine_name' => $machine_name,
      'formatter_id' => $formatter_id,
      'formatter_label' => $formatter_label,
      'formatter_description' => $formatter_description,
      'field_id' => $field_id,
      'formatter_class' => $formatter_class,
    ]);

    // Create the destination directory.
    if (!is_dir($directory)) {
      if (!mkdir($directory, 0775, TRUE) && !is_dir($directory)) {
        $io->error("Unable to create directory: $directory");
        return Command::FAILURE;
      }
    }

    // Write the generated file.
    if (file_put_contents($filename, $content) === FALSE) {
      $io->error("Unable to write file: $filename");
      return Command::FAILURE;
    }

    $io->success("Generated Field Formatter: $filename");

    return Command::SUCCESS;
  }

}
