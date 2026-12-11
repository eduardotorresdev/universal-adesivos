import {
    Bar,
    BarChart,
    CartesianGrid,
    ResponsiveContainer,
    Tooltip,
    XAxis,
    YAxis,
} from "recharts";

export type ResgateDia = {
    dia: string;
    resgates: number;
    desconto: number;
};

interface CuponsSerieChartProps {
    serie: ResgateDia[];
    height?: number;
}

// Mesma linguagem visual do SerieChart de Recomendações; laranja do CMS.
const COR = "#ff870f";

// "2026-07-03" -> "03/07" (rótulo curto do eixo X).
const rotuloDia = (dia: string): string => {
    const [, mes, d] = dia.split("-");
    return `${d}/${mes}`;
};

// Barras (não curva suave): com dados esparsos a interpolação de uma área
// "monotone" desenha valores > 0 em dias sem resgate — barras só existem
// onde houve resgate de verdade.
export const CuponsSerieChart = ({
    serie,
    height = 240,
}: CuponsSerieChartProps) => {
    const dados = serie.map((dia) => ({ ...dia, rotulo: rotuloDia(dia.dia) }));

    return (
        <ResponsiveContainer width="100%" height={height}>
            <BarChart
                data={dados}
                margin={{ top: 8, right: 12, left: -12, bottom: 0 }}
            >
                <CartesianGrid strokeDasharray="3 3" stroke="#F2F2F2" />
                <XAxis
                    dataKey="rotulo"
                    tick={{ fontSize: 12, fill: "#6c6c6c" }}
                    tickLine={false}
                    axisLine={{ stroke: "#d7d7d7" }}
                />
                <YAxis
                    allowDecimals={false}
                    tick={{ fontSize: 12, fill: "#6c6c6c" }}
                    tickLine={false}
                    axisLine={false}
                    width={40}
                />
                <Tooltip
                    cursor={{ fill: "rgba(255, 135, 15, 0.08)" }}
                    contentStyle={{
                        borderRadius: 10,
                        border: "1px solid #d7d7d7",
                        fontSize: 13,
                    }}
                />
                <Bar
                    dataKey="resgates"
                    name="Resgates"
                    fill={COR}
                    fillOpacity={0.85}
                    radius={[4, 4, 0, 0]}
                    maxBarSize={36}
                    isAnimationActive={false}
                />
            </BarChart>
        </ResponsiveContainer>
    );
};
