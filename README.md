# archim/runtime-symfony-bundle

What every [ArchIM](https://github.com/ByDomain/ArchIM) module needs in a Symfony kernel, once per kernel whatever
modules it runs. A module's bundle (`archim/<module>-symfony-bundle`) requires it.

## What it provides

- The kernel's Ecotone: its service name (its address on the Distributed Bus), a database transaction around every
  command, the event store on the kernel's Doctrine connection, the Distributed Bus over AMQP and the default error
  channel.
- Messaging (`archim/messaging`): the outbox of public events, error handling with a dead letter, replies across
  deployments, and re-publication of the histories of the kernel's modules (`archim:republish`).
- `ModuleAddresses`: where the modules this kernel sends commands to are reached, by default at their own name.
- The errors of the modules' HTTP APIs as `application/problem+json` (RFC 9457), with the problem types every module
  shares (`ArchIM\RuntimeSymfonyBundle\Http\ProblemType`), and `JsonBody`, which reads a request's JSON.
- `GET /health` and `GET /ready`: the kernel serves requests; its database and broker can be reached.
- `Installations`: when each module of the kernel was installed, so that the configuration meant for a module's
  installation is applied until then and never again (ADR 0026), in `archim_installations`, created by the runtime's
  own Doctrine migration, run with the modules' migrations when the kernel enables DoctrineMigrationsBundle.

## Configuration

```yaml
archim_runtime:
    service_name: party                  # required
    connection: default                  # the Doctrine DBAL connection of the event store and the outbox
    amqp_dsn: '%env(AMQP_DSN)%'          # required
    module_addresses:
        party: master_data
    api_prefixes: [/party/v1]            # prepended by the modules' bundles; errors under them are problems
```

```yaml
# config/routes.yaml
archim_runtime:
    resource: '@ArchIMRuntimeBundle/config/routes.php'
```

Requires `DoctrineBundle` and `EcotoneSymfonyBundle` in the kernel. Symfony 7.4 or 8.

## Documentation

- [Using a module][using-a-module]: installing a module's bundle, and what to run on every deployment.
- Decision: [Symfony bundles between the modules and their runtime packages][adr-0024].

## License

Apache License 2.0: see the `LICENSE` file.

[using-a-module]: https://github.com/ByDomain/ArchIM/blob/master/docs/knowledge-base/engineering/using-a-module.md
[adr-0024]: https://github.com/ByDomain/ArchIM/blob/master/docs/adr/0024-symfony-bundles-between-modules-and-runtime-packages.md
