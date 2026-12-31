ARG drupalversion='12.0.x'
ARG phpversion='8.5'
ARG postgresqlversion='18'
ARG chadoschema='teapot'
FROM tripalproject/tripaldocker:drupal${drupalversion}-php${phpversion}-pgsql${postgresqlversion}-noChado

## Ensures that we don't make assumptions about the name of Chado
## And sets us up to test multiple Chado instances.
ARG chadoschema
ARG drupalversion

WORKDIR /var/www/drupal/web

COPY ./ /var/www/drupal/web/modules/contrib/tripal_devtools

RUN case "${drupalversion}" in \
      10* | 11.0* | 11.1* | 11.2* | 11.3* | 11.4*) \
        dr="drush" ;; \
      *) \
        dr="dr" ;; \
    esac \
  && service postgresql restart \
  && $dr trp-install-chado --schema-name=${chadoschema} \
  && $dr trp-prep-chado --schema-name=${chadoschema} \
  && $dr en tripal_devtools --yes \
  && service postgresql stop
