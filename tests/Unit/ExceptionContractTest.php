<?php

declare(strict_types=1);

/*
 * This file is part of the jonasarts/phpqrcode-bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests\Unit;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\BadRequestHttpException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\InvalidConfigurationException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\PHPQRCodeException;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\UnexpectedValueException;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCode;
use jonasarts\Bundle\PHPQRCodeBundle\PHPQRCode\PHPQRCodeInterface;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use ReflectionClass;
use ReflectionMethod;
use SplFileInfo;
use Symfony\Component\Routing\Attribute\Route;
use Throwable;

/**
 * Exception convention (CLAUDE.md): the bundle throws only its own exceptions,
 * all under one base interface, each extending the SPL or framework exception
 * it replaces; the public API documents what it throws.
 *
 * Exceptions of chillerlan/php-qrcode pass through the service unchanged in
 * 8.x (wrapped in 9.0); they are thrown there, not by a `throw new` in src/,
 * so the throw sweep does not see them.
 */
final class ExceptionContractTest extends TestCase
{
    private const string SRC = __DIR__.'/../../src';

    /** Each own exception and the exact class it extends (thrown before 8.3, or the SPL class). */
    private const array PARENTS = [
        BadRequestHttpException::class => \Symfony\Component\HttpKernel\Exception\BadRequestHttpException::class,
        InvalidConfigurationException::class => \Symfony\Component\Config\Definition\Exception\InvalidConfigurationException::class,
        UnexpectedValueException::class => \UnexpectedValueException::class,
    ];

    /**
     * Swept over src/Exception/: every class is listed with its parent, final,
     * implements the base interface and extends exactly the listed SPL or
     * Symfony exception of the same short name, so a `catch` for the exception
     * the bundle threw before keeps working.
     */
    public function testEveryOwnExceptionIsFinalAndExtendsTheExceptionItReplaces(): void
    {
        $classes = [];

        foreach (glob(self::SRC.'/Exception/*.php') ?: [] as $file) {
            $class = 'jonasarts\Bundle\PHPQRCodeBundle\Exception\\'.basename($file, '.php');
            if (!class_exists($class)) {
                continue; // the base interface
            }

            $this->assertArrayHasKey($class, self::PARENTS, $class.' is not listed with the exception it replaces');
            $reflection = new ReflectionClass($class);
            $this->assertTrue($reflection->isFinal(), $class.' is not final');
            $this->assertTrue($reflection->implementsInterface(PHPQRCodeException::class), $class.' does not implement '.PHPQRCodeException::class);
            $this->assertSame(self::PARENTS[$class], get_parent_class($class), $class.' does not extend the exception it replaces');
            $this->assertSame($reflection->getShortName(), (new ReflectionClass(self::PARENTS[$class]))->getShortName(), $class.' does not have the short name of its parent');
            $classes[] = $class;
        }

        $this->assertEqualsCanonicalizing(array_keys(self::PARENTS), $classes);
    }

    /**
     * Swept over every PHP file in src/, by tokens: every `throw` is a
     * `throw new <Class>` (a rethrow, a helper or a factory call fails here,
     * because the class it throws cannot be checked), and each class resolves,
     * through the file's imports, to one that implements the base interface. A
     * thrown SPL or framework exception, or \Exception itself, fails here.
     */
    public function testEveryThrownExceptionImplementsTheBaseInterface(): void
    {
        $throws = 0;

        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($file->getPathname());
            preg_match('/^namespace\s+([^;]+);/m', $code, $namespace);
            $imports = $this->imports($code);
            $tokens = array_values(array_filter(
                token_get_all($code),
                static fn (array|string $token): bool => !\is_array($token) || !\in_array($token[0], [\T_WHITESPACE, \T_COMMENT, \T_DOC_COMMENT], true),
            ));

            foreach ($tokens as $i => $token) {
                if (!\is_array($token) || \T_THROW !== $token[0]) {
                    continue;
                }

                $new = $tokens[$i + 1] ?? null;
                $name = $tokens[$i + 2] ?? null;
                $site = $file->getFilename().':'.$token[2];
                $this->assertTrue(\is_array($new) && \T_NEW === $new[0], $site.': only `throw new <Class>` is allowed');
                $this->assertTrue(\is_array($name) && \in_array($name[0], [\T_STRING, \T_NAME_QUALIFIED, \T_NAME_FULLY_QUALIFIED], true), $site.': only `throw new <Class>` is allowed');

                $resolved = $this->resolve($name[1], $imports, $namespace[1] ?? '');
                $this->assertTrue(
                    is_subclass_of($resolved, PHPQRCodeException::class),
                    sprintf('%s throws %s, which does not implement %s', $site, $resolved, PHPQRCodeException::class),
                );
                ++$throws;
            }
        }

        // the sweep has to see the throw sites, or it proves nothing
        $this->assertGreaterThanOrEqual(7, $throws);
    }

    /**
     * Swept over the public API (the service interface and class, every route
     * action of the controller): each method documents what it throws, every
     * type of every `@throws` (also in a union) names a Throwable class that
     * exists (resolved through the file's imports), and the service class
     * documents exactly what its interface does.
     */
    public function testThePublicApiDocumentsWhatItThrows(): void
    {
        $methods = [];

        foreach ([PHPQRCodeInterface::class, PHPQRCode::class] as $class) {
            foreach ((new ReflectionClass($class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
                $methods[] = $method;
            }
        }

        foreach ((new ReflectionClass(PHPQRCodeController::class))->getMethods(ReflectionMethod::IS_PUBLIC) as $method) {
            if ([] !== $method->getAttributes(Route::class)) {
                $methods[] = $method;
            }
        }

        $documented = [];

        foreach ($methods as $method) {
            $name = $method->class.'::'.$method->getName().'()';
            preg_match_all('/@throws\s+([\w\\\\|]+)/', (string) $method->getDocComment(), $tags);
            $this->assertNotSame([], $tags[1], $name.' has no @throws');

            $declaring = $method->getDeclaringClass();
            $imports = $this->imports((string) file_get_contents((string) $declaring->getFileName()));
            $types = [];

            foreach ($tags[1] as $tag) {
                foreach (explode('|', $tag) as $class) {
                    $resolved = $this->resolve($class, $imports, $declaring->getNamespaceName());
                    $this->assertTrue(is_a($resolved, Throwable::class, true), sprintf('%s documents @throws %s, which is not a Throwable class', $name, $resolved));
                    $types[] = $resolved;
                }
            }

            sort($types);
            $documented[$name] = $types;
        }

        // generatePNG/generateSVG on interface and class, four route actions
        $this->assertCount(8, $documented);

        foreach (['generatePNG', 'generateSVG'] as $method) {
            $this->assertSame(
                $documented[PHPQRCodeInterface::class.'::'.$method.'()'],
                $documented[PHPQRCode::class.'::'.$method.'()'],
                $method.': the class documents other exceptions than its interface',
            );
        }
    }

    /**
     * @param array<string, string> $imports
     */
    private function resolve(string $class, array $imports, string $namespace): string
    {
        return match (true) {
            str_starts_with($class, '\\') => substr($class, 1),
            isset($imports[$class]) => $imports[$class],
            default => $namespace.'\\'.$class,
        };
    }

    /**
     * @return iterable<SplFileInfo>
     */
    private function sourceFiles(): iterable
    {
        /** @var SplFileInfo $file */
        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(self::SRC, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
            if ('php' === $file->getExtension()) {
                yield $file;
            }
        }
    }

    /**
     * Imported classes of a PHP file, keyed by alias (or short name).
     *
     * @return array<string, string>
     */
    private function imports(string $code): array
    {
        preg_match_all('/^use\s+([^;\s]+)(?:\s+as\s+(\w+))?;/m', $code, $uses, \PREG_SET_ORDER);

        $imports = [];
        foreach ($uses as $use) {
            $imports[$use[2] ?? substr(strrchr('\\'.$use[1], '\\') ?: '', 1)] = $use[1];
        }

        return $imports;
    }
}
