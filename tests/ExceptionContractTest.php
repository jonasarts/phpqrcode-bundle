<?php

declare(strict_types=1);

/*
 * This file is part of the PHP QR Code bundle package.
 *
 * (c) Jonas Hauser <symfony@jonasarts.com>
 *
 * This source file is subject to the MIT license that is bundled
 * with this source code in the file LICENSE.
 */

namespace jonasarts\Bundle\PHPQRCodeBundle\Tests;

use jonasarts\Bundle\PHPQRCodeBundle\Controller\PHPQRCodeController;
use jonasarts\Bundle\PHPQRCodeBundle\Exception\PHPQRCodeException;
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
    private const string SRC = __DIR__.'/../src';

    /**
     * Swept over src/Exception/: every class is final, implements the base
     * interface and extends the SPL or framework exception of the same short
     * name, so a `catch` for the exception the bundle threw before keeps
     * working.
     */
    public function testEveryOwnExceptionIsFinalAndExtendsTheExceptionItReplaces(): void
    {
        $classes = 0;

        foreach (glob(self::SRC.'/Exception/*.php') ?: [] as $file) {
            $class = 'jonasarts\Bundle\PHPQRCodeBundle\Exception\\'.basename($file, '.php');
            if (!class_exists($class)) {
                continue; // the base interface
            }

            $reflection = new ReflectionClass($class);
            $parent = $reflection->getParentClass();
            $this->assertTrue($reflection->isFinal(), $class.' is not final');
            $this->assertTrue($reflection->implementsInterface(PHPQRCodeException::class), $class.' does not implement '.PHPQRCodeException::class);
            $this->assertNotFalse($parent, $class.' has no parent class');
            $this->assertSame($reflection->getShortName(), $parent->getShortName(), $class.' does not extend the exception of the same name');
            $this->assertTrue(
                $parent->isInternal() || str_starts_with($parent->getName(), 'Symfony\\Component\\'),
                $class.' extends '.$parent->getName().', neither an SPL nor a Symfony exception',
            );
            ++$classes;
        }

        $this->assertSame(3, $classes);
    }

    /**
     * Swept over every PHP file in src/: each class thrown resolves, through the
     * file's imports, to a class that implements the base interface. A thrown
     * SPL or framework exception, or \Exception itself, fails here.
     */
    public function testEveryThrownExceptionImplementsTheBaseInterface(): void
    {
        $throws = 0;

        foreach ($this->sourceFiles() as $file) {
            $code = (string) file_get_contents($file->getPathname());
            preg_match('/^namespace\s+([^;]+);/m', $code, $namespace);
            preg_match_all('/\bthrow\s+new\s+(\\\\?[\w\\\\]+)/', $code, $thrown);
            $imports = $this->imports($code);

            foreach ($thrown[1] as $class) {
                $resolved = match (true) {
                    str_starts_with($class, '\\') => substr($class, 1),
                    isset($imports[$class]) => $imports[$class],
                    default => ($namespace[1] ?? '').'\\'.$class,
                };

                $this->assertTrue(
                    is_subclass_of($resolved, PHPQRCodeException::class),
                    sprintf('%s throws %s, which does not implement %s', $file->getFilename(), $resolved, PHPQRCodeException::class),
                );
                ++$throws;
            }
        }

        // the sweep has to see the throw sites, or it proves nothing
        $this->assertGreaterThanOrEqual(7, $throws);
    }

    /**
     * Swept over the public API (the service interface and class, every route
     * action of the controller): each method documents what it throws, and
     * every `@throws` names a Throwable class that exists (resolved through the
     * file's imports), so a typo or a stale class name fails here.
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

        $documented = 0;

        foreach ($methods as $method) {
            $name = $method->class.'::'.$method->getName().'()';
            preg_match_all('/@throws\s+(\\\\?[\w\\\\]+)/', (string) $method->getDocComment(), $tags);
            $this->assertNotSame([], $tags[1], $name.' has no @throws');

            $file = (string) $method->getDeclaringClass()->getFileName();
            $imports = $this->imports((string) file_get_contents($file));
            $namespace = $method->getDeclaringClass()->getNamespaceName();

            foreach ($tags[1] as $class) {
                $resolved = match (true) {
                    str_starts_with($class, '\\') => substr($class, 1),
                    isset($imports[$class]) => $imports[$class],
                    default => $namespace.'\\'.$class,
                };

                $this->assertTrue(is_a($resolved, Throwable::class, true), sprintf('%s documents @throws %s, which is not a Throwable class', $name, $resolved));
            }

            ++$documented;
        }

        // generatePNG/generateSVG on interface and class, four route actions
        $this->assertSame(8, $documented);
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
