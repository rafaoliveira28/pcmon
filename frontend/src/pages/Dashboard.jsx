import React, { useState, useEffect } from 'react';
import { Monitor, Activity, Clock, Users, User, Zap } from 'lucide-react';
import StatCard from '../components/StatCard';
import ActivityTable from '../components/ActivityTable';
import ActivityChart from '../components/ActivityChart';
import { windowActivityService, computerService } from '../services/api';
import axios from 'axios';
import { format, subDays } from 'date-fns';
import { BarChart, Bar, XAxis, YAxis, CartesianGrid, Tooltip, Legend, ResponsiveContainer } from 'recharts';

const API_BASE_URL = import.meta.env.VITE_API_BASE_URL || 'http://pcmon.uniware.net.br:8090';

const Dashboard = () => {
  const [activities, setActivities] = useState([]);
  const [userInactivityData, setUserInactivityData] = useState([]);
  const [topAppsData, setTopAppsData] = useState([]);
  const [loading, setLoading] = useState(true);
  const [stats, setStats] = useState({
    totalActivities: 0,
    totalComputers: 0,
    activeComputers: 0,
    activeUsers: 0,
    activeApps: 0,
  });

  useEffect(() => {
    loadDashboardData();
  }, []);

  // Cada bloco carrega de forma independente: uma consulta lenta ou com erro
  // não impede os demais de aparecerem
  const loadDashboardData = () => {
    loadActivitiesAndStatus();
    loadComputers();
    loadInactivity();
    loadTopApps();
  };

  const loadActivitiesAndStatus = async () => {
    const statusPromise = computerService.getAllActivityStatus()
      .catch(() => ({ success: false, data: [] }));

    let recentActivities = [];
    try {
      setLoading(true);
      const response = await windowActivityService.getAll({ limit: 50, page: 1 });

      if (response.success) {
        recentActivities = response.data;
        setActivities(response.data);
        setStats(prev => ({
          ...prev,
          totalActivities: response.pagination?.total || 0,
        }));
      }
    } catch (error) {
      console.error('Erro ao carregar atividades:', error);
    } finally {
      setLoading(false);
    }

    const statusResponse = await statusPromise;
    if (statusResponse.success) {
      const activeUsers = new Set(
        statusResponse.data
          .filter(s => s.status === 'active')
          .map(s => s.username)
      );

      // Aplicativos únicos nas últimas atividades de usuários ativos
      const activeApps = new Set(
        recentActivities
          .filter(a => activeUsers.has(a.username))
          .map(a => a.executable)
      );

      setStats(prev => ({
        ...prev,
        activeUsers: activeUsers.size,
        activeApps: activeApps.size,
      }));
    }
  };

  const loadComputers = async () => {
    try {
      const response = await computerService.getAll();
      if (response.success) {
        setStats(prev => ({
          ...prev,
          totalComputers: response.data.length,
          activeComputers: response.data.filter(c => c.status === 'active').length,
        }));
      }
    } catch (error) {
      console.error('Erro ao carregar computadores:', error);
    }
  };

  const loadInactivity = async () => {
    try {
      const response = await axios.get(`${API_BASE_URL}/api/activity-periods`, {
        params: { period_type: 'inactive' }
      });

      if (response.data.success) {
        // Agregar tempo de inatividade por usuário
        const inactivityByUser = {};
        response.data.data.forEach(period => {
          inactivityByUser[period.username] =
            (inactivityByUser[period.username] || 0) + (parseInt(period.duration_seconds) || 0);
        });

        // Top 5 usuários com mais tempo inativo
        const topInactive = Object.entries(inactivityByUser)
          .sort((a, b) => b[1] - a[1])
          .slice(0, 5)
          .map(([username, seconds]) => ({
            name: username,
            hours: parseFloat((seconds / 3600).toFixed(2)),
          }));

        setUserInactivityData(topInactive);
      }
    } catch (error) {
      console.error('Erro ao carregar inatividade:', error);
    }
  };

  const loadTopApps = async () => {
    try {
      const response = await axios.get(`${API_BASE_URL}/api/top-applications`, {
        params: {
          limit: 5,
          startDate: format(subDays(new Date(), 6), 'yyyy-MM-dd')
        }
      });

      if (response.data.success) {
        setTopAppsData(response.data.data.map(app => ({
          name: app.executable.replace('.exe', '').substring(0, 15),
          value: parseFloat((parseInt(app.total_seconds) / 3600).toFixed(2)), // Converter para horas
          seconds: parseInt(app.total_seconds)
        })));
      }
    } catch (error) {
      console.error('Erro ao carregar aplicativos:', error);
    }
  };

  // Dados do gráfico já vêm prontos do backend
  const chartData = topAppsData;

  return (
    <div className="w-full px-6 py-8" style={{ maxWidth: '90vw', margin: '0 auto' }}>
      <div className="mb-8">
        <h1 className="text-3xl font-bold text-gray-900">Dashboard</h1>
        <p className="text-gray-600 mt-2">Visão geral do monitoramento de computadores</p>
      </div>

      {/* Cards de Estatísticas */}
      <div className="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-6 mb-8">
        <StatCard
          title="Total de Atividades"
          value={stats.totalActivities}
          icon={Activity}
          color="blue"
        />
        <StatCard
          title="Computadores"
          value={stats.totalComputers}
          subtitle={`${stats.activeComputers} ativos`}
          icon={Monitor}
          color="green"
        />
        <StatCard
          title="Usuários Ativos"
          value={stats.activeUsers}
          subtitle="Em tempo real"
          icon={Users}
          color="purple"
        />
        <StatCard
          title="Aplicativos Ativos"
          value={stats.activeApps}
          subtitle="Em uso agora"
          icon={Zap}
          color="orange"
        />
      </div>

      {/* Gráfico */}
      <div className="bg-white rounded-lg shadow-md p-6 mb-8">
        <h2 className="text-xl font-semibold text-gray-800 mb-4">
          Top 5 Aplicativos por Tempo de Uso (horas, últimos 7 dias)
        </h2>
        <ActivityChart data={chartData} type="bar" />
      </div>

      {/* Grafico de Tempo de Inatividade dos Usuarios */}
      {userInactivityData.length > 0 && (
        <div className="bg-white rounded-lg shadow-md p-6 mb-8">
          <h2 className="text-xl font-semibold text-gray-800 mb-4">
            Top 5 Usuarios por Tempo de Inatividade (horas)
          </h2>
          <ResponsiveContainer width="100%" height={300}>
            <BarChart data={userInactivityData}>
              <CartesianGrid strokeDasharray="3 3" />
              <XAxis dataKey="name" />
              <YAxis label={{ value: 'Horas', angle: -90, position: 'insideLeft' }} />
              <Tooltip 
                formatter={(value) => [`${value}h`, 'Tempo Inativo']}
                labelStyle={{ color: '#374151' }}
              />
              <Bar dataKey="hours" fill="#ef4444" />
            </BarChart>
          </ResponsiveContainer>
        </div>
      )}

      {/* Tabela de Atividades Recentes */}
      <div className="bg-white rounded-lg shadow-md p-6">
        <h2 className="text-xl font-semibold text-gray-800 mb-4">
          Atividades Recentes
        </h2>
        <ActivityTable activities={activities} loading={loading} />
      </div>
    </div>
  );
};

export default Dashboard;
