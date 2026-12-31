<?php

declare(strict_types=1);

namespace Drupal\tripal_devtools\Command;

use Drupal\Core\Extension\Exception\UnknownExtensionException;
use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFilter;

/**
 * Generates a Tripal extension module.
 */
#[AsCommand(
  name: 'tripal:extension-module',
  description: 'Generates a Tripal extension module',
)]
final class TripalExtensionModuleGenerator extends Command {

  /**
   * Constructs the Tripal extension module generator.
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

    $question->setValidator(static function ($value): string {
      $value = trim((string) $value);

      if (!preg_match('/^[a-z][a-z0-9_]*$/', $value)) {
        throw new \RuntimeException(
          'The module machine name must contain only lowercase '
          . 'letters, numbers, and underscores, and start with a letter.'
        );
      }

      return $value;
    });

    $machine_name = $helper->ask($input, $output, $question);

    // Human-readable module name.
    $default_name = ucwords(
      str_replace('_', ' ', $machine_name)
    );

    $question = new Question(
      'Module name: ',
      $default_name,
    );

    $question->setValidator(static function ($value): string {
      $value = trim((string) $value);

      if ($value === '') {
        throw new \RuntimeException('Module name is required.');
      }

      return $value;
    });

    $name = $helper->ask($input, $output, $question);

    // Module description.
    $question = new Question(
      'Module description: ',
      'Provides additional functionality for the site.',
    );

    $question->setValidator(static function ($value): string {
      $value = trim((string) $value);

      if ($value === '') {
        throw new \RuntimeException('Module description is required.');
      }

      return $value;
    });

    $description = $helper->ask($input, $output, $question);

    // Module package.
    $question = new Question(
      'Package: ',
      'Tripal Extension',
    );

    $package = $helper->ask($input, $output, $question);

    // Module dependencies.
    $question = new Question(
      'Dependencies (comma separated): ',
      'tripal, tripal_chado',
    );

    $dependencies_encoded = $helper->ask(
      $input,
      $output,
      $question,
    );

    $dependencies = $this->buildDependencies(
      $dependencies_encoded,
    );

    // Optional module file.
    $question = new ConfirmationQuestion(
      'Would you like to create the module file? [Y/n] ',
      TRUE,
    );

    $create_module = $helper->ask(
      $input,
      $output,
      $question,
    );

    // Optional install file.
    $question = new ConfirmationQuestion(
      'Would you like to create install file '
      . '(install tasks + creating tables)? [y/N] ',
      FALSE,
    );

    $create_install = $helper->ask(
      $input,
      $output,
      $question,
    );

    // Optional permissions file.
    $question = new ConfirmationQuestion(
      'Would you like to create permissions.yml file? [y/N] ',
      FALSE,
    );

    $create_permissions = $helper->ask(
      $input,
      $output,
      $question,
    );

    // Optional settings form.
    $question = new ConfirmationQuestion(
      'Would you like to create settings form? [Y/n] ',
      TRUE,
    );

    $create_form = $helper->ask(
      $input,
      $output,
      $question,
    );

    // Template variables.
    $vars = [
      'machine_name' => $machine_name,
      'name' => $name,
      'description' => $description,
      'package' => $package,
      'dependencies' => $dependencies,
      'class_prefix' => str_replace(
        ' ',
        '',
        ucwords(str_replace('_', ' ', $machine_name)),
      ),
      'permissions' => $create_permissions,
      'form' => $create_form,
    ];

    // Locate the generator templates.
    $template_directory = dirname(__DIR__, 2) . '/templates/generator/tripal_extension_module';

    $loader = new FilesystemLoader($template_directory);

    $twig = new Environment($loader, [
      'autoescape' => FALSE,
      'strict_variables' => TRUE,
    ]);

    // Register the filters used by the existing templates.
    $twig->addFilter(new TwigFilter(
      'camelize',
      static function (string $value): string {
        return str_replace(
          ' ',
          '',
          ucwords(str_replace('_', ' ', $value)),
        );
      },
    ));

    $twig->addFilter(new TwigFilter(
      'u2h',
      static function (string $value): string {
        return str_replace('_', '-', $value);
      },
    ));

    // Files to generate.
    $files = [];

    // Required module information file.
    $files[] = [
      'path' => $machine_name . '/' . $machine_name . '.info.yml',
      'template' => 'module.info.yml.twig',
    ];

    // Optional module file.
    if ($create_module) {
      $files[] = [
        'path' => $machine_name . '/' . $machine_name . '.module',
        'template' => 'module.module.twig',
      ];
    }

    // Optional install file.
    if ($create_install) {
      $files[] = [
        'path' => $machine_name . '/' . $machine_name . '.install',
        'template' => 'module.install.twig',
      ];
    }

    // Optional permissions file.
    if ($create_permissions) {
      $files[] = [
        'path' => $machine_name . '/' . $machine_name . '.permissions.yml',
        'template' => 'module.permissions.yml.twig',
      ];
    }

    // Optional settings form and configuration files.
    if ($create_form) {
      $files[] = [
        'path' => $machine_name
          . '/src/Form/'
          . $vars['class_prefix']
          . 'SettingsForm.php',
        'template' => 'SettingsForm.php.twig',
      ];

      $files[] = [
        'path' => $machine_name
          . '/config/schema/'
          . $machine_name
          . '.schema.yml',
        'template' => 'module.schema.yml.twig',
      ];

      $files[] = [
        'path' => $machine_name
          . '/'
          . $machine_name
          . '.links.menu.yml',
        'template' => 'module.links.menu.twig',
      ];

      $files[] = [
        'path' => $machine_name
          . '/'
          . $machine_name
          . '.routing.yml',
        'template' => 'module.routing.yml.twig',
      ];
    }

    // Determine the destination directory.
    $destination = getcwd();

    if ($destination === FALSE) {
      $io->error('Unable to determine the current working directory.');
      return Command::FAILURE;
    }

    // Check all destinations before generating any files.
    foreach ($files as $file) {
      $filename = $destination . '/' . $file['path'];

      if (file_exists($filename)) {
        $io->error("File already exists: $filename");
        return Command::FAILURE;
      }
    }

    // Render all templates before writing files.
    $generated = [];

    foreach ($files as $file) {
      $filename = $destination . '/' . $file['path'];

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

    $io->success(
      "Tripal extension module '$machine_name' generated successfully."
    );

    return Command::SUCCESS;
  }

  /**
   * Builds an array of module dependencies from a comma-separated string.
   *
   * Drupal core dependencies are sorted before contributed dependencies.
   *
   * @param string|null $dependencies_encoded
   *   Comma-separated module dependencies.
   *
   * @return array
   *   The normalized and sorted dependencies.
   */
  private function buildDependencies(?string $dependencies_encoded): array {

    $dependencies = $dependencies_encoded
      ? explode(',', $dependencies_encoded)
      : [];

    foreach ($dependencies as &$dependency) {
      $dependency = str_replace(
        ' ',
        '_',
        trim(strtolower($dependency)),
      );

      // Already namespaced dependencies are preserved.
      if (str_contains($dependency, ':')) {
        continue;
      }

      // Dependencies should use {project}:{module}.
      $project = $dependency;

      try {
        $package = $this->moduleList
          ->getExtensionInfo($dependency)['package'] ?? NULL;

        if ($package === 'Core') {
          $project = 'drupal';
        }
      }
      catch (UnknownExtensionException) {
        // The module may not be installed or available.
      }

      $dependency = $project . ':' . $dependency;
    }

    unset($dependency);

    // Sort Drupal core dependencies first.
    $dependency_sorter = static function (
      string $a,
      string $b,
    ): int {

      $a_is_drupal = str_starts_with($a, 'drupal:');
      $b_is_drupal = str_starts_with($b, 'drupal:');

      if ($a_is_drupal xor $b_is_drupal) {
        return $a_is_drupal ? -1 : 1;
      }

      return $a <=> $b;
    };

    uasort($dependencies, $dependency_sorter);

    return array_values($dependencies);
  }

}
