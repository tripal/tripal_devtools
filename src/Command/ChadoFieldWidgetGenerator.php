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
 * Generates a Chado Field Widget.
 */
#[AsCommand(
  name: 'tripal-chado:field-widget',
  description: 'Generates a Chado Field Widget to be used with an existing Chado Field.',
)]
final class ChadoFieldWidgetGenerator extends Command {

  /**
   * Constructs the Chado Field Widget generator.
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

    // Field Widget ID.
    $question = new Question(
      'Field Widget ID: ',
      'chado_example_widget',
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

    $widget_id = $helper->ask($input, $output, $question);

    // Field Widget Label.
    $default_label = ucwords(
      str_replace('_', ' ', $widget_id)
    );

    $question = new Question(
      'Field Widget Label: ',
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

    $widget_label = $helper->ask($input, $output, $question);

    // Field Widget Description.
    $question = new Question('Field Widget Description: ');
    $widget_description = $helper->ask($input, $output, $question);

    // Default Field Type ID.
    $default_field_id = preg_replace(
      '/_widget$/',
      '',
      $widget_id,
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

    // Field Widget Class.
    $default_class = str_replace(
      ' ',
      '',
      ucwords(str_replace('_', ' ', $widget_id)),
    );

    $question = new Question(
      'Field Widget Class: ',
      $default_class,
    );

    $question->setValidator(function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[A-Z][a-zA-Z0-9]*$/', $value)) {
        throw new \RuntimeException('Invalid PHP class name.');
      }

      return $value;
    });

    $widget_class = $helper->ask($input, $output, $question);

    // Locate the target module.
    $module_path = $this->moduleList->getPath($machine_name);

    $directory = $module_path . '/src/Plugin/Field/FieldWidget';

    $filename = $directory . '/' . $widget_class . '.php';

    // Do not overwrite existing files.
    if (file_exists($filename)) {
      $io->error("File already exists: $filename");
      return Command::FAILURE;
    }

    // Locate the generator template.
    $template_directory = dirname(__DIR__, 2) . '/templates/generator/chado_field';

    $loader = new FilesystemLoader($template_directory);
    $twig = new Environment($loader, [
      'autoescape' => FALSE,
      'strict_variables' => TRUE,
    ]);

    // Render the existing Twig template.
    $content = $twig->render('chado-field-widget.twig', [
      'machine_name' => $machine_name,
      'widget_id' => $widget_id,
      'widget_label' => $widget_label,
      'widget_description' => $widget_description,
      'field_id' => $field_id,
      'widget_class' => $widget_class,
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

    $io->success("Generated Chado Field Widget: $filename");

    return Command::SUCCESS;
  }

}
