ARG drupalversion='12.0.x'
ARG phpversion='8.5'
ARG postgresqlversion='18'
FROM tripalproject/tripaldocker:drupal${drupalversion}-php${phpversion}-pgsql${postgresqlversion}-noChado

## Ensures that we don't make assumptions about the name of Chado
## And sets us up to test multiple Chado instances.
ARG chadoschema='teapot'
ARG drupalversion

WORKDIR /var/www/drupal/web

COPY ./ /var/www/drupal/web/modules/contrib/tripal_devtools

RUN if [ "${drupalversion#11.4}" != "${drupalversion}" ]; then \
      dr="drush"; \
    else \
      dr="dr"; \
    fi \
  && service postgresql restart \
  && $dr trp-install-chado --schema-name=${chadoschema} \
  && $dr trp-prep-chado --schema-name=${chadoschema} \
  && $dr en tripal_devtools --yes \
  && service postgresql stop
