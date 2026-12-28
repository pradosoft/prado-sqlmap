<?php

/**
 * ISqlMapInterceptor interface file.
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @link https://github.com/pradosoft/prado
 * @license https://github.com/pradosoft/prado/blob/master/LICENSE
 */

namespace Prado\Data\SqlMap\Plugin;

/**
 * ISqlMapInterceptor interface.
 *
 * An interceptor is a plugin that wraps statement execution. The manager
 * holds the interceptors: a `<plugin interceptor="">` element of the
 * configuration file or {@see \Prado\Data\SqlMap\TSqlMapManager::addInterceptor()}
 * registers one. The interceptors of a manager form a chain in registration order.
 *
 * {@see intercept} receives each invocation. It returns the result of
 * {@see TSqlMapInvocation::proceed()}, or a result of its own. An interceptor
 * is serialized with a cached manager.
 *
 * ```php
 * class TTimingInterceptor implements ISqlMapInterceptor
 * {
 *     public function intercept(TSqlMapInvocation $invocation): mixed
 *     {
 *         $start = microtime(true);
 *         try {
 *             return $invocation->proceed();
 *         } finally {
 *             Prado::trace($invocation->getStatementId() . ': ' . (microtime(true) - $start), 'SqlMap');
 *         }
 *     }
 * }
 * ```
 *
 * @author Brad Anderson <belisoful@icloud.com>
 * @since 2.0.0 (prado-sqlmap)
 */
interface ISqlMapInterceptor
{
	/**
	 * Handles an invocation.
	 * @param TSqlMapInvocation $invocation the invocation.
	 * @return mixed the result of the invocation.
	 */
	public function intercept(TSqlMapInvocation $invocation): mixed;
}
