<?php

declare(strict_types=1);

namespace Drupal\tripal_devtools\Command;

use Drupal\Core\Extension\ModuleExtensionList;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\QuestionHelper;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Question\ChoiceQuestion;
use Symfony\Component\Console\Question\ConfirmationQuestion;
use Symfony\Component\Console\Question\Question;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Yaml\Yaml;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

/**
 * Generates README compatibility grids and GitHub workflow files.
 */
#[AsCommand(
  name: 'tripal-admin:readme-grid',
  description: 'Generates the Drupal by PHP version compatibility grid for the README and associated GitHub workflow files.',
)]
final class AdminReadmeGridGenerator extends Command {

  /**
   * The main workflow file.
   *
   * @var string
   */
  private const WORKFLOW_FILE = 'ALL-phpunit.yml';

  /**
   * The main workflow directory.
   *
   * @var string
   */
  private const WORKFLOW_DIR = '.github/workflows';

  /**
   * Workflow stack version YAML keys.
   *
   * @var array
   */
  private const WORKFLOW_VERSION = [
    'php' => 'php-version',
    'drupal' => 'drupal-version',
    'pgsql' => 'pgsql-version',
  ];

  /**
   * Workflow configuration values.
   *
   * @var array
   */
  private const WORKFLOW_OPTION = [
    'name' => 'PHPUnit',
    'branches' => [
      '4.x',
    ],
    'cron' => '0 6 * * *',
    'test' => 'running-tests',
    'checkout' => 'actions/checkout@v6',
    'run' => 'tripal/test-tripal-action@v1.8',
  ];

  /**
   * The workflow template file.
   *
   * @var string
   */
  private const WORKFLOW_TEMPLATE = 'readme-grid-workflow.twig';

  /**
   * Constructs the README grid generator.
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

    // Locate the requested module.
    $module_path = $this->moduleList->getPath($machine_name);
    $module_path = realpath($module_path);

    if ($module_path === FALSE) {
      $io->error('Unable to locate module directory.');
      return Command::FAILURE;
    }

    // Locate the main PHPUnit workflow.
    $workflow_directory = $module_path
      . '/' . self::WORKFLOW_DIR;

    $module_phpunit = $workflow_directory
      . '/' . self::WORKFLOW_FILE;

    $is_package = FALSE;

    $io->note(
      'We use the PHPUnit matrixed workflow to determine '
      . 'the combinations being tested.'
    );

    $io->note(
      'Specifically, we expect a GitHub workflow named '
      . self::WORKFLOW_FILE
      . ' containing jobs.run-tests.strategy.matrix.'
    );

    if (!file_exists($module_phpunit)) {

      // The module may be part of a package containing multiple modules.
      $parent_path = dirname($module_path);

      $parent_workflow = $parent_path
        . '/' . self::WORKFLOW_DIR
        . '/' . self::WORKFLOW_FILE;

      if (!file_exists($parent_workflow)) {
        $io->error(
          'Failed to load the PHPUnit YAML workflow file.'
        );
        return Command::FAILURE;
      }

      $module_path = $parent_path;
      $workflow_directory = $module_path
        . '/' . self::WORKFLOW_DIR;

      $module_phpunit = $parent_workflow;
      $is_package = TRUE;
    }

    // Determine which modules the workflow should test.
    $apply_module = [$machine_name];

    if ($is_package) {

      $question = new ConfirmationQuestion(
        'We located the GitHub workflow in the parent directory: '
        . $module_path
        . '. This implies the module is part of a package. '
        . 'Is the module part of a package? [Y/n] ',
        TRUE,
      );

      $confirm_is_package = $helper->ask(
        $input,
        $output,
        $question,
      );

      if (!$confirm_is_package) {
        $io->error(
          'Could not find the workflow directory. '
          . 'Ensure .github/workflows exists in the module directory.'
        );
        return Command::FAILURE;
      }

      // Discover other modules in the package.
      $sub_modules = [];

      foreach (scandir($module_path) as $sub_module) {
        if (in_array($sub_module, ['.', '..', $machine_name], TRUE)) {
          continue;
        }

        $sub_dir = $module_path . '/' . $sub_module;

        if (!is_dir($sub_dir)) {
          continue;
        }

        foreach (scandir($sub_dir) as $file) {
          if (str_ends_with($file, '.info.yml')) {
            $sub_modules[] = $sub_module;
            break;
          }
        }
      }

      if ($sub_modules) {

        $question = new ConfirmationQuestion(
          'The package contains modules ['
          . implode(', ', array_merge([$machine_name], $sub_modules))
          . ']. Apply workflow to all modules? [Y/n] ',
          TRUE,
        );

        $apply_all = $helper->ask(
          $input,
          $output,
          $question,
        );

        foreach ($sub_modules as $sub_module) {

          if ($apply_all) {
            $apply_module[] = $sub_module;
            continue;
          }

          $question = new ConfirmationQuestion(
            'Apply workflow to sub-module '
            . $sub_module
            . '? [Y/n] ',
            TRUE,
          );

          if ($helper->ask($input, $output, $question)) {
            $apply_module[] = $sub_module;
          }
        }
      }
    }

    // Confirm removal of existing workflow files.
    $question = new ConfirmationQuestion(
      'This command expects existing badge-focused workflow files '
      . '(e.g. MAIN-phpunit-VERSIONCOMBO.yml) to be deleted already. '
      . 'Have you deleted them? [Y/n] ',
      TRUE,
    );

    if (!$helper->ask($input, $output, $question)) {
      $io->writeln(
        'Exited workflow grid generator. '
        . 'Delete the existing badge-focused workflow files '
        . 'and run this command again.'
      );

      return Command::SUCCESS;
    }

    // Parse the main PHPUnit workflow.
    try {
      $parse_build = Yaml::parseFile($module_phpunit);
    }
    catch (\Throwable $e) {
      $io->error(
        'Unable to parse workflow YAML: ' . $e->getMessage()
      );
      return Command::FAILURE;
    }

    $strategy_matrix = $parse_build['jobs']['run-tests']['strategy']['matrix']
      ?? [];

    if (empty($strategy_matrix)) {
      $io->error(
        'Failed to load workflow strategy matrix information.'
      );
      return Command::FAILURE;
    }

    // Validate required matrix dimensions.
    foreach (self::WORKFLOW_VERSION as $key) {
      if (
        !isset($strategy_matrix[$key])
        || !is_array($strategy_matrix[$key])
        || !$strategy_matrix[$key]
      ) {
        $io->error("Missing or empty workflow matrix: $key");
        return Command::FAILURE;
      }
    }

    $php_versions = $strategy_matrix[
      self::WORKFLOW_VERSION['php']
    ];

    $drupal_versions = $strategy_matrix[
      self::WORKFLOW_VERSION['drupal']
    ];

    $pgsql_versions = $strategy_matrix[
      self::WORKFLOW_VERSION['pgsql']
    ];

    // Build the complete technology stack.
    $webserver_stack = [];

    foreach ($php_versions as $php) {
      foreach ($drupal_versions as $drupal) {
        foreach ($pgsql_versions as $pgsql) {
          $webserver_stack[$php][$drupal][] = $pgsql;
        }
      }
    }

    // Apply matrix exclusions.
    foreach ($strategy_matrix['exclude'] ?? [] as $exclude) {

      $excluded_php = $exclude[
        self::WORKFLOW_VERSION['php']
      ] ?? NULL;

      $excluded_drupal = $exclude[
        self::WORKFLOW_VERSION['drupal']
      ] ?? NULL;

      $excluded_pgsql = $exclude[
        self::WORKFLOW_VERSION['pgsql']
      ] ?? NULL;

      foreach ($webserver_stack as $php => &$drupal_stack) {

        if (
          $excluded_php !== NULL
          && (string) $excluded_php !== (string) $php
        ) {
          continue;
        }

        foreach ($drupal_stack as $drupal => &$pgsql_stack) {

          if (
            $excluded_drupal !== NULL
            && (string) $excluded_drupal !== (string) $drupal
          ) {
            continue;
          }

          if ($excluded_pgsql === NULL) {
            unset($drupal_stack[$drupal]);
            continue;
          }

          $pgsql_stack = array_values(
            array_filter(
              $pgsql_stack,
              static fn($version): bool =>
                (string) $version !== (string) $excluded_pgsql,
            )
          );

          if (!$pgsql_stack) {
            unset($drupal_stack[$drupal]);
          }
        }

        unset($pgsql_stack);
      }

      unset($drupal_stack);
    }

    // Prepare the README grid.
    $grid_header = array_merge(
      ['PHP\Drupal'],
      $drupal_versions,
    );

    // Ask whether a Drupal version column should be removed.
    $header_choices = array_merge(
      ['none - Keep all columns'],
      $drupal_versions,
    );

    $question = new ChoiceQuestion(
      'Select grid column header to remove',
      $header_choices,
      0,
    );

    $selected_header = $helper->ask(
      $input,
      $output,
      $question,
    );

    $remove_drupal = $selected_header === $header_choices[0]
      ? NULL
      : $selected_header;

    // Remove the selected Drupal version from the display.
    if ($remove_drupal !== NULL) {
      $grid_header = array_values(
        array_filter(
          $grid_header,
          static fn($value): bool =>
            (string) $value !== (string) $remove_drupal,
        )
      );
    }

    // Setup template variables.
    $vars = self::WORKFLOW_OPTION;

    $vars['module_directory_name'] = $machine_name;
    $vars['apply_module'] = implode(', ', $apply_module);
    $vars['stack'] = [];

    // Locate the Twig template.
    $template_directory = dirname(__DIR__, 2) . '/templates/generator/tripal_admin';

    $template_file = $template_directory
      . '/' . self::WORKFLOW_TEMPLATE;

    if (!file_exists($template_file)) {
      $io->error('Workflow template file does not exist.');
      return Command::FAILURE;
    }

    $loader = new FilesystemLoader($template_directory);

    $twig = new Environment($loader, [
      'autoescape' => FALSE,
      'strict_variables' => TRUE,
    ]);

    // Generate the README grid and workflow definitions.
    $grid_rows = [];
    $badge_rows = [];
    $files = [];

    foreach ($webserver_stack as $php => $drupal_pgsql) {

      $row = [];
      $badges = [];

      $row['PHP\Drupal'] = '**PHP' . $php . '**';

      foreach ($drupal_versions as $drupal) {

        // Skip the Drupal version removed from the grid.
        if (
          $remove_drupal !== NULL
          && (string) $remove_drupal === (string) $drupal
        ) {
          continue;
        }

        if (empty($drupal_pgsql[$drupal])) {
          $row[$drupal] = '';
          continue;
        }

        // Simplify the Drupal version for filenames.
        $drupal_simplified = $this->simplifyDrupalVersion(
          (string) $drupal
        );

        // README badge reference.
        $grid = '[Grid'
          . str_replace('.', '', (string) $php)
          . '-'
          . str_replace(
            ['_', 'x'],
            '',
            $drupal_simplified,
          )
          . '-Badge]';

        // Workflow filename.
        $filename = 'MAIN-phpunit-php'
          . $php
          . '_D'
          . $drupal_simplified
          . '.yml';

        $row[$drupal] = '!' . $grid;

        // GitHub Actions badge URL.
        $badge_url = 'https://github.com/'
          . $machine_name
          . '/'
          . $machine_name
          . '/actions/workflows/'
          . $filename
          . '/badge.svg';

        $badges[$drupal] = $grid . ': ' . $badge_url;

        // Select the highest PostgreSQL version remaining.
        $pgsql = max($drupal_pgsql[$drupal]);

        // Store stack configuration for the workflow template.
        $vars['stack'][$filename] = [
          'php' => $php,
          'drupal' => $drupal,
          'pgsql' => $pgsql,
        ];

        $files[$filename] = [
          'path' => $workflow_directory . '/' . $filename,
          'template' => self::WORKFLOW_TEMPLATE,
          'filename' => $filename,
        ];
      }

      $grid_rows[] = array_values($row);
      $badge_rows[] = $badges;
    }

    // Check all destination files before writing anything.
    foreach ($files as $file) {
      if (file_exists($file['path'])) {
        $io->error(
          'Workflow file already exists: ' . $file['path']
        );
        return Command::FAILURE;
      }
    }

    // Render all workflows before writing files.
    $generated = [];

    try {
      foreach ($files as $file) {

        $template_vars = $vars;
        $template_vars['filename'] = $file['filename'];

        $generated[$file['path']] = $twig->render(
          $file['template'],
          $template_vars,
        );
      }
    }
    catch (\Throwable $e) {
      $io->error(
        'Unable to render workflow template: '
        . $e->getMessage()
      );
      return Command::FAILURE;
    }

    // Ensure the workflow directory exists.
    if (!is_dir($workflow_directory)) {
      if (
        !mkdir($workflow_directory, 0775, TRUE)
        && !is_dir($workflow_directory)
      ) {
        $io->error(
          'Unable to create workflow directory: '
          . $workflow_directory
        );
        return Command::FAILURE;
      }
    }

    // Write the generated workflows.
    foreach ($generated as $filename => $content) {

      if (file_put_contents($filename, $content) === FALSE) {
        $io->error(
          'Unable to write workflow file: ' . $filename
        );
        return Command::FAILURE;
      }

      $io->writeln('Generated: ' . $filename);
    }

    // Display the README compatibility grid.
    $io->writeln(
      PHP_EOL
      . 'Copy and paste the table grid below into the README file.'
      . PHP_EOL
    );

    $table = new Table($output);

    $table->setStyle('markdown');
    $table->setHeaders($grid_header);
    $table->setRows($grid_rows);
    $table->render();

    // Display the badge references.
    $io->writeln(PHP_EOL . 'Badge references:' . PHP_EOL);

    foreach ($badge_rows as $badges) {
      foreach ($badges as $badge) {
        $io->writeln($badge);
      }
    }

    $io->success(
      'README compatibility grid and GitHub workflows generated successfully.'
    );

    return Command::SUCCESS;
  }

  /**
   * Simplifies a Drupal version for use in workflow filenames.
   *
   * @param string $drupal
   *   The Drupal version.
   *
   * @return string
   *   The simplified Drupal version.
   */
  private function simplifyDrupalVersion(string $drupal): string {

    // Example: 10.4.x-dev becomes 10_4x.
    if (
      preg_match(
        '/^(\w+)\.(\w+)\.(\w+)(-dev)*$/',
        $drupal,
        $matches,
      )
    ) {
      return $matches[1]
        . '_'
        . $matches[2]
        . $matches[3];
    }

    // Example: 11.x-dev becomes 11x.
    if (
      preg_match(
        '/^(\w+)\.x-dev$/',
        $drupal,
        $matches,
      )
    ) {
      return $matches[1] . 'x';
    }

    return str_replace(
      ['.', '-dev'],
      '',
      $drupal,
    );
  }

}
