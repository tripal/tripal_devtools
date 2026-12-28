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
 * Generates a Tripal Field Type, Widget, and Formatter.
 */
#[AsCommand(
  name: 'tripal:field',
  description: 'Generates a Tripal Field Type, Widget and Formatter for fields not interacting with Chado.',
)]
final class TripalFieldGenerator extends Command {

  /**
   * Constructs the Tripal Field generator.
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

    // Validators shared by multiple prompts.
    $id_validator = static function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[a-z][a-z0-9_]*[a-z0-9]$/', $value)) {
        throw new \RuntimeException(
          'The value must consist of lowercase alphanumeric characters '
          . 'and underscores, start with a letter, and not end with an underscore.'
        );
      }

      return $value;
    };

    $label_validator = static function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[a-zA-Z][a-zA-Z0-9 -]*[a-zA-Z0-9]$/', $value)) {
        throw new \RuntimeException(
          'The label must be alphanumeric and may contain spaces or hyphens.'
        );
      }

      return $value;
    };

    $class_validator = static function ($value): string {
      $value = (string) $value;

      if (!preg_match('/^[A-Z][a-zA-Z0-9]*$/', $value)) {
        throw new \RuntimeException('Invalid PHP class name.');
      }

      return $value;
    };

    // Field Type ID.
    $question = new Question(
      'Field Type | ID: ',
      $machine_name . '_example',
    );
    $question->setValidator($id_validator);
    $field_id = $helper->ask($input, $output, $question);

    // Field Type Label.
    $default_label = ucwords(
      str_replace('_', ' ', $field_id)
    ) . ' Field Type';

    $question = new Question(
      'Field Type | Label: ',
      $default_label,
    );
    $question->setValidator($label_validator);
    $field_label = $helper->ask($input, $output, $question);

    // Field Type Description.
    $question = new Question('Field Type | Description: ');
    $field_description = $helper->ask($input, $output, $question);

    // Field Term.
    $question = new Question(
      'Field Type | Term (IdSpace:Accession): ',
      'rdfs:type',
    );

    $question->setValidator(static function ($value): string {
      $value = (string) $value;

      if (!str_contains($value, ':')) {
        throw new \RuntimeException(
          'The value must be an ID Space and Accession separated by a colon '
          . '(e.g. rdfs:type).'
        );
      }

      return $value;
    });

    $field_term = $helper->ask($input, $output, $question);

    // Field Type Class.
    $default_field_class = str_replace(
      ' ',
      '',
      ucwords(str_replace('_', ' ', $field_id)),
    ) . 'TypeItem';

    $question = new Question(
      'Field Type | Class: ',
      $default_field_class,
    );
    $question->setValidator($class_validator);
    $field_class = $helper->ask($input, $output, $question);

    // Field Category.
    $question = new Question(
      'Field Category: ',
      'tripal',
    );
    $question->setValidator($id_validator);
    $field_category = $helper->ask($input, $output, $question);

    // Field Widget ID.
    $question = new Question(
      'Field Widget | ID: ',
      $field_id . '_widget',
    );
    $question->setValidator($id_validator);
    $widget_id = $helper->ask($input, $output, $question);

    // Field Widget Label.
    $default_widget_label = ucwords(
      str_replace('_', ' ', $widget_id)
    );

    $question = new Question(
      'Field Widget | Label: ',
      $default_widget_label,
    );
    $question->setValidator($label_validator);
    $widget_label = $helper->ask($input, $output, $question);

    // Field Widget Description.
    $question = new Question('Field Widget | Description: ');
    $widget_description = $helper->ask($input, $output, $question);

    // Field Widget Class.
    $default_widget_class = str_replace(
      ' ',
      '',
      ucwords(str_replace('_', ' ', $widget_id)),
    );

    $question = new Question(
      'Field Widget | Class: ',
      $default_widget_class,
    );
    $question->setValidator($class_validator);
    $widget_class = $helper->ask($input, $output, $question);

    // Field Formatter ID.
    $question = new Question(
      'Field Formatter | ID: ',
      $field_id . '_formatter',
    );
    $question->setValidator($id_validator);
    $formatter_id = $helper->ask($input, $output, $question);

    // Field Formatter Label.
    $default_formatter_label = ucwords(
      str_replace('_', ' ', $formatter_id)
    );

    $question = new Question(
      'Field Formatter | Label: ',
      $default_formatter_label,
    );
    $question->setValidator($label_validator);
    $formatter_label = $helper->ask($input, $output, $question);

    // Field Formatter Description.
    $question = new Question('Field Formatter | Description: ');
    $formatter_description = $helper->ask($input, $output, $question);

    // Field Formatter Class.
    $default_formatter_class = str_replace(
      ' ',
      '',
      ucwords(str_replace('_', ' ', $formatter_id)),
    );

    $question = new Question(
      'Field Formatter | Class: ',
      $default_formatter_class,
    );
    $question->setValidator($class_validator);
    $formatter_class = $helper->ask($input, $output, $question);

    // Locate the target module.
    $module_path = $this->moduleList->getPath($machine_name);

    // Locate the generator templates.
    $template_directory = dirname(__DIR__, 2) . '/templates/generator/tripal_field';

    $loader = new FilesystemLoader($template_directory);
    $twig = new Environment($loader, [
      'autoescape' => FALSE,
      'strict_variables' => TRUE,
    ]);

    // Variables shared by the three templates.
    $vars = [
      'machine_name' => $machine_name,
      'field_id' => $field_id,
      'field_label' => $field_label,
      'field_description' => $field_description,
      'field_term' => $field_term,
      'field_class' => $field_class,
      'field_category' => $field_category,
      'widget_id' => $widget_id,
      'widget_label' => $widget_label,
      'widget_description' => $widget_description,
      'widget_class' => $widget_class,
      'formatter_id' => $formatter_id,
      'formatter_label' => $formatter_label,
      'formatter_description' => $formatter_description,
      'formatter_class' => $formatter_class,
    ];

    // Files to generate.
    $files = [
      [
        'directory' => 'src/Plugin/Field/FieldType',
        'filename' => $field_class . '.php',
        'template' => 'tripal-field-type.twig',
      ],
      [
        'directory' => 'src/Plugin/Field/FieldWidget',
        'filename' => $widget_class . '.php',
        'template' => 'tripal-field-widget.twig',
      ],
      [
        'directory' => 'src/Plugin/Field/FieldFormatter',
        'filename' => $formatter_class . '.php',
        'template' => 'tripal-field-formatter.twig',
      ],
    ];

    // Check all destinations before generating any files.
    foreach ($files as $file) {
      $filename = $module_path
        . '/' . $file['directory']
        . '/' . $file['filename'];

      if (file_exists($filename)) {
        $io->error("File already exists: $filename");
        return Command::FAILURE;
      }
    }

    // Render all templates before writing any files.
    $generated = [];

    foreach ($files as $file) {
      $filename = $module_path
        . '/' . $file['directory']
        . '/' . $file['filename'];

      $generated[$filename] = $twig->render(
        $file['template'],
        $vars,
      );
    }

    // Write generated files.
    foreach ($generated as $filename => $content) {
      $directory = dirname($filename);

      if (!is_dir($directory)) {
        if (!mkdir($directory, 0775, TRUE) && !is_dir($directory)) {
          $io->error("Unable to create directory: $directory");
          return Command::FAILURE;
        }
      }

      if (file_put_contents($filename, $content) === FALSE) {
        $io->error("Unable to write file: $filename");
        return Command::FAILURE;
      }

      $io->writeln("Generated: $filename");
    }

    $io->success('Tripal Field Type, Widget, and Formatter generated successfully.');

    return Command::SUCCESS;
  }

}
